"""Exercise the actual Laravel Redis worker. Each worker processes at most one job."""
from contextlib import contextmanager
from datetime import datetime
import hashlib
import json
import subprocess
import time


class Pipeline:
    def __init__(self, command, root, env):
        self.command = command
        self.root = root
        self.options = dict(env=env, cwd=root, stdin=subprocess.DEVNULL,
                            creationflags=subprocess.CREATE_NO_WINDOW)
        self.serial = 0
        self.failures = []

    def call(self, *args):
        data = subprocess.check_output([*self.command, *args], timeout=30, **self.options)
        return json.loads(data)

    @contextmanager
    def worker(self, mode="normal"):
        self.serial += 1
        trace = self.root / f"worker{self.serial}"
        process = subprocess.Popen([*self.command, "worker", trace.name, mode],
                                   stdout=subprocess.PIPE, **self.options)
        try:
            if mode.startswith("pause-"):
                deadline = time.monotonic() + 25
                while not trace.with_suffix(".paused").exists():
                    assert time.monotonic() < deadline and process.poll() is None, "barrier not reached"
                    time.sleep(0.02)
            yield process, trace
        finally:
            if process.poll() is None:
                process.kill()
            process.wait(timeout=5)
            process.stdout.close()

    def finish(self, worker, job, attempt=1, failure=None):
        process, trace = worker
        try:
            output = process.communicate(timeout=60)[0]
        except subprocess.TimeoutExpired:
            print("Worker timed out", "before JobProcessing" if not trace.exists() else
                  [json.loads(line)[0] for line in trace.read_bytes().splitlines()], flush=True)
            raise
        events = [json.loads(line) for line in trace.read_bytes().splitlines()]
        assert process.returncode == 0 and output == b"0", (process.returncode, output)
        assert events[0] == ["start", job, attempt], events
        expected = ["release", job, 10, failure] if failure else ["done", job]
        assert events[-1] == expected, events
        return events[1:-1]

    def once(self, job, mode="normal", **expected):
        with self.worker(mode) as worker:
            return self.finish(worker, job, **expected)

    def verify(self, slug, specs, events, *, complete=True, delivered=True, queue=0, analyses=None,
               clients=None, managers=None):
        state = self.call("state", slug)
        assert state["queue"] == queue and state["failed"] == 0, state
        assert state["used"] == int(bool(specs)) + int(slug == "C"), state
        assert len(state["leads"]) == int(bool(specs)), state
        assert len(state["messages"]) == 2 * len(specs), state
        if complete:
            intent, = state["deliveries"]
            assert intent["status"] == "delivered" and intent["current_attempt_id"] == state["attempts"][-1]["id"]
            receipt = state["attempts"][-1]
            assert receipt["status"] == "delivered" and receipt["telegram_message_id"] == 501
            assert receipt["telegram_chat_id"] == "900"
            assert len(state["attempts"]) == len(managers or [True])
        history, expected = [], []
        def endpoint(rotated):
            suffix = "-new" if rotated else ""
            return hashlib.sha256(f"https://api.telegram.org/bot123:probe-{slug}{suffix}/sendMessage".encode()).hexdigest()
        for index, spec in enumerate(specs):
            lead, = state["leads"]
            _, chat, message_id = spec.split(":")
            assert lead["external_chat_id"] == chat
            if slug == "FM" and complete:
                assert lead["score"] == 8 and lead["phone"] is None and lead["ai_summary"] == "changed", lead
            else:
                assert lead["score"] == (9 if slug == "B" else 91), lead
                assert lead["phone"] == "+12025550123" and lead["ai_summary"] == specs[-1], lead
            assert lead["temperature"] == ("cold" if slug == "B" else "hot"), lead
            assert lead["status"] == ("handoff" if complete else "qualified"), lead
            incoming, outgoing = state["messages"][2 * index:2 * index + 2]
            assert incoming["lead_id"] == outgoing["lead_id"] == lead["id"]
            assert incoming["direction"] == "incoming" and incoming["telegram_message_id"] == message_id
            assert incoming["content"] == spec and outgoing["direction"] == "outgoing"
            meta = outgoing["ai_metadata"]
            assert meta["incoming_message_id"] == incoming["id"] and meta["delivered"] is delivered, meta
            assert meta["notify_owner"] is (index == 0), meta
            reply = f"kb-{slug}|{spec}"
            assert outgoing["content"] == reply, outgoing
            expected.append(["analyze", f"kb-{slug}", spec, [*history, spec]])
            history.extend([spec, reply])
        analysis = [e for e in events if e[0] == "analyze"]
        client = [e for e in events if e[0] == "client"]
        manager = [e for e in events if e[0] == "manager"]
        assert len(events) == len(analysis) + len(client) + len(manager)
        assert analysis == (expected if analyses is None else analyses), analysis
        attempts = clients if clients is not None else [True] * len(specs)
        assert [e[5] for e in client] == attempts, client
        assert [e[5] for e in manager] == (managers if managers is not None else [True]), manager
        for i, event in enumerate(client):
            spec = specs[min(i, len(specs) - 1)]
            assert event[1:5] == ["POST", endpoint(slug == "RB"), spec.split(":")[1], f"kb-{slug}|{spec}"], event
        for event in manager:
            assert event[1:4] == ["POST", endpoint(slug in ("RB", "RC")), "900"], event
            assert "+12025550123" in event[4], event
            lines = event[4].splitlines()
            if "Скоринг: 91/100" not in lines or f"Резюме: {specs[0]}" not in lines:
                self.failures.append(f"{slug}: hot alert must use the triggering analysis {specs[0]} (91/100)")
                print("FAIL", self.failures[-1], "actual score and summary:",
                      [line.split(": ", 1)[-1] for line in event[4].splitlines()[-2:]], flush=True)
        print(f"{slug} quota={state['used']}/2 messages={len(state['messages'])} "
              f"analysis={len(analysis)} client={attempts} manager={[e[5] for e in manager]} "
              f"queue={queue}", flush=True)
        return state

    def overlap(self, slug, first, second, phase, independent=False):
        # Both jobs must update last_webhook_at before the INSERT's FK lock can
        # block the competing integration update. Resume it at SELECT FOR UPDATE.
        b, a = self.call("push", second, first)
        with self.worker("pause-lock") as right, self.worker("pause-" + phase) as left:
            right[1].with_suffix(".resume").touch()
            wait = self.call("wait")
            print(slug, phase, wait, flush=True)
            if not independent:
                assert wait and wait["tbl"] == "workspaces" and wait["kind"] == "RECORD", wait
                assert left[0].poll() is None and right[0].poll() is None
            else:
                assert left[0].poll() is None and (wait or right[0].poll() is not None)
            left[1].with_suffix(".resume").touch()
            first_events = self.finish(left, a)
            second_events = self.finish(right, b)
        return first_events, second_events

    def retry(self, slug, mode):
        spec = slug + ":7:1"
        job, = self.call("push", spec)
        crash = mode == "pause-http"
        if crash:
            with self.worker(mode) as (process, trace):
                assert self.call("state", slug)["reserved"].keys() == {job}
                process.kill()
                assert process.wait(timeout=5) != 0
                start, *events = [json.loads(line) for line in trace.read_bytes().splitlines()]
                assert start == ["start", job, 1]
        else:
            failure = ("Injected analysis failure" if slug == "E"
                       else "Telegram delivery failed; retry the saved response.")
            events = self.once(job, mode, failure=failure)
        analyze = ["analyze", "kb-" + slug, spec, [spec]]
        state = self.verify(slug, [] if slug == "E" else [spec], events, complete=False,
                            delivered=False, queue=1, analyses=[analyze],
                            clients=[] if slug == "E" else [slug != "FC"],
                            managers=[])
        pending = state["reserved" if crash else "delayed"]
        assert pending.keys() == {job}, pending
        # Redis score is the actual eligibility timestamp. No repush, clock change or queue edits.
        delay = pending[job] - time.time()
        assert delay <= (66 if crash else 11), delay
        print(slug, "waiting for Redis eligibility, seconds:", round(max(0, delay), 1), flush=True)
        time.sleep(max(0, delay + 0.1))
        events += self.once(job, attempt=2)
        events += self.manager(slug)
        final = self.verify(slug, [spec], events, analyses=[analyze] * (2 if slug == "E" else 1),
                            clients=[True, True] if crash else {"FC": [False, True]}.get(slug, [True]),
                            managers=[True])
        if slug != "E":
            assert final["leads"][0]["id"] == state["leads"][0]["id"]
            assert [m["id"] for m in final["messages"]] == [m["id"] for m in state["messages"]]

    def manager(self, slug, mode="normal"):
        job, = self.call("state", slug)["ready"]
        return self.once(job, mode)

    def manager_retry(self, slug):
        spec = slug + ":7:1"
        job, = self.call("push", spec)
        events = self.once(job) + self.manager(slug, "fail-manager")
        before = self.verify(slug, [spec], events, complete=False, managers=[False])
        intent, = before["deliveries"]
        assert intent["status"] == "pending" and before["attempts"][0]["error_code"] == "telegram_429"
        if slug == "FM":
            assert self.call("change", slug)
        delay = datetime.fromisoformat(intent["available_at"]).timestamp() - time.time()
        assert delay <= 11
        time.sleep(max(0, delay + 0.1))
        assert self.call("recover") == 0
        retry, = self.call("state", slug)["ready"]
        with self.worker("pause-accepted") as sending:
            if slug == "MP":
                duplicate = self.call("duplicate", slug)
                assert self.once(duplicate) == []
            self.call("late", slug)
            active = self.call("state", slug)
            assert [a["status"] for a in active["attempts"]] == ["failed", "sending"]
            assert active["deliveries"][0]["status"] == "sending"
            sending[1].with_suffix(".resume").touch()
            events += self.finish(sending, retry)
        after = self.verify(slug, [spec], events, managers=[False, True])
        assert before["messages"] == after["messages"]
        assert [e[4] for e in events if e[0] == "manager"].count(events[-1][4]) == 2

    def interruptions(self):
        # Kill three real workers, then wait once for all Redis reservation deadlines.
        records, lost = {}, set()
        for slug, mode in [("PD", "pause-dispatch"), ("CL", "pause-claim"), ("GM", "pause-accepted")]:
            job, = self.call("push", slug + ":7:1")
            events = []
            if slug != "PD":
                events = self.once(job)
                job, = self.call("state", slug)["ready"]
            with self.worker(mode) as (process, trace):
                process.kill()
                assert process.wait(timeout=5) != 0
                start, *partial = [json.loads(line) for line in trace.read_bytes().splitlines()]
                assert start == ["start", job, 1]
            events += partial
            lost.add(job)
            state = self.call("state", slug)
            assert job in state["reserved"] and not state["ready"]
            assert state["messages"][1]["ai_metadata"]["delivered"] is True
            assert state["deliveries"][0]["status"] == ("pending" if slug == "PD" else "sending")
            if slug == "PD":
                assert self.call("recover") == 0
                events += self.manager(slug)
            records[slug] = events
        assert set(state["reserved"]) == lost
        delay = max(state["reserved"].values()) - time.time()
        assert delay <= 66
        print("PD CL GM: waiting for lease and Redis recovery", flush=True)
        time.sleep(max(0, delay + 0.1))
        assert self.call("recover") == 0
        for _ in range(3):
            with self.worker() as worker:
                process, trace = worker
                process.wait(timeout=30)
                job = json.loads(trace.read_bytes().splitlines()[0])[1]
                lost.remove(job)
                assert self.finish(worker, job, attempt=2) == []
        assert not lost and self.call("recover") == 0
        for slug, events in records.items():
            state = self.verify(slug, [slug + ":7:1"], events, complete=slug == "PD",
                                managers=[] if slug == "CL" else [True])
            if slug != "PD":
                attempt, = state["attempts"]
                assert state["deliveries"][0]["status"] == attempt["status"] == "unknown"
                assert attempt["error_code"] == "lease_expired" and attempt["telegram_message_id"] is None
                self.call("late", slug)
                assert self.call("state", slug)["attempts"] == [attempt]

    def rotations(self):
        for slug in ("RB", "RD", "RC", "RA"):
            spec = slug + ":7:1"
            job, = self.call("push", spec)
            if slug in ("RB", "RD"):
                assert self.call("rotate", slug) == int(slug == "RB")
                events = self.once(job) + self.manager(slug)
            else:
                events = self.once(job)
                before = self.call("state", slug)
                alert, = before["ready"]
                phase = "pause-claim" if slug == "RC" else "pause-accepted"
                with self.worker(phase) as sending:
                    assert self.call("rotate", slug) == 1
                    assert self.once(self.call("duplicate", slug)) == []
                    sending[1].with_suffix(".resume").touch()
                    events += self.finish(sending, alert)
                assert self.call("state", slug)["messages"] == before["messages"]
            self.verify(slug, [spec], events)

    def run(self):
        wrong = {**self.options, "env": {**self.options["env"], "LG_REDIS_PID": "-1"}}
        refused = subprocess.run([*self.command, "migrate"], capture_output=True, timeout=30, **wrong)
        assert refused.returncode == 78 and b"Redis identity" in refused.stderr, refused.stderr
        assert self.call("migrate") == 0
        self.rotations()

        a, b = self.call("push", "AS:7:1", "AS:7:1")
        self.verify("AS", ["AS:7:1"], self.once(a) + self.once(b) + self.manager("AS"))
        for slug, first, second, phase, specs in [
            ("AP", "AP:7:1", "AP:7:1", "analysis", ["AP:7:1"]),
            ("B", "B:7:2", "B:7:1", "analysis", ["B:7:2", "B:7:1"]),
            ("C", "C:7:1", "C:8:1", "analysis", ["C:7:1"]),
            ("H", "H:7:1", "H:7:1", "http", ["H:7:1"]),
        ]:
            left, right = self.overlap(slug, first, second, phase)
            self.verify(slug, specs, left + right + self.manager(slug))
        left, right = self.overlap("D", "D1:7:1", "D2:7:1", "analysis", independent=True)
        for job in self.call("state", "D1")["ready"]:
            alert, = self.once(job)
            (left if "D1:7:1" in alert[4] else right).append(alert)
        self.verify("D1", ["D1:7:1"], left)
        self.verify("D2", ["D2:7:1"], right)
        self.manager_retry("FM")
        self.manager_retry("MP")
        self.interruptions()
        for slug, mode in [("E", "fail-analysis"), ("FC", "fail-client"), ("G", "pause-http")]:
            self.retry(slug, mode)
        return self.failures
