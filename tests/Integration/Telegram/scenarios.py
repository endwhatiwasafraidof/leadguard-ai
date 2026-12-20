"""Exercise the actual Laravel Redis worker. Each worker processes at most one job."""
from contextlib import contextmanager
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
        history, expected = [], []
        url = f"https://api.telegram.org/botprobe-{slug}/sendMessage"
        for index, spec in enumerate(specs):
            lead, = state["leads"]
            _, chat, message_id = spec.split(":")
            assert lead["external_chat_id"] == chat and lead["score"] == (9 if slug == "B" else 91), lead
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
            assert event[1:5] == ["POST", url, spec.split(":")[1], f"kb-{slug}|{spec}"], event
        for event in manager:
            assert event[1:4] == ["POST", url, "900"], event
            if specs[0] not in event[4] or "91/100" not in event[4]:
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
                            delivered=slug == "FM", queue=1, analyses=[analyze],
                            clients=[] if slug == "E" else [slug != "FC"],
                            managers=[False] if slug == "FM" else [])
        pending = state["reserved" if crash else "delayed"]
        assert pending.keys() == {job}, pending
        # Redis score is the actual eligibility timestamp. No repush, clock change or queue edits.
        delay = pending[job] - time.time()
        assert delay <= (66 if crash else 11), delay
        print(slug, "waiting for Redis eligibility, seconds:", round(max(0, delay), 1), flush=True)
        time.sleep(max(0, delay + 0.1))
        events += self.once(job, attempt=2)
        final = self.verify(slug, [spec], events, analyses=[analyze] * (2 if slug == "E" else 1),
                            clients={"FC": [False, True], "G": [True, True]}.get(slug, [True]),
                            managers=[False, True] if slug == "FM" else [True])
        if slug != "E":
            assert [m["id"] for m in final["messages"]] == [m["id"] for m in state["messages"]]

    def run(self):
        wrong = {**self.options, "env": {**self.options["env"], "LG_REDIS_PID": "-1"}}
        refused = subprocess.run([*self.command, "migrate"], capture_output=True, timeout=30, **wrong)
        assert refused.returncode == 78 and b"Redis identity" in refused.stderr, refused.stderr
        assert self.call("migrate") == 0

        a, b = self.call("push", "AS:7:1", "AS:7:1")
        self.verify("AS", ["AS:7:1"], self.once(a) + self.once(b))
        for slug, first, second, phase, specs in [
            ("AP", "AP:7:1", "AP:7:1", "analysis", ["AP:7:1"]),
            ("B", "B:7:2", "B:7:1", "analysis", ["B:7:2", "B:7:1"]),
            ("C", "C:7:1", "C:8:1", "analysis", ["C:7:1"]),
            ("H", "H:7:1", "H:7:1", "http", ["H:7:1"]),
        ]:
            left, right = self.overlap(slug, first, second, phase)
            self.verify(slug, specs, left + right)
        left, right = self.overlap("D", "D1:7:1", "D2:7:1", "analysis", independent=True)
        self.verify("D1", ["D1:7:1"], left)
        self.verify("D2", ["D2:7:1"], right)
        for slug, mode in [("E", "fail-analysis"), ("FC", "fail-client"),
                           ("FM", "fail-manager"), ("G", "pause-http")]:
            self.retry(slug, mode)
        return self.failures
