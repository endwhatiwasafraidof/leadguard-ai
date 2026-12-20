"""Explicit Windows/OSPanel integration run. No project environment is inherited."""
import argparse
import base64
from contextlib import ExitStack
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tempfile
import time

from scenarios import Pipeline

HERE = Path(__file__).resolve().parent


def port():
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        return sock.getsockname()[1]


def stop(process):
    if process.poll() is None:
        process.kill()
    process.wait(timeout=10)


def serve(stack, command, folder, env, ready):
    log = folder / "startup.log"
    with log.open("wb") as stream:
        process = subprocess.Popen(command, env=env, cwd=folder, stdout=stream,
                                   stderr=subprocess.STDOUT, stdin=subprocess.DEVNULL,
                                   creationflags=subprocess.CREATE_NO_WINDOW)
    stack.callback(stop, process)
    deadline = time.monotonic() + 40
    while time.monotonic() < deadline and process.poll() is None:
        if ready in log.read_bytes().lower():
            return process.pid
        time.sleep(0.1)
    # Server startup diagnostics may include generated credentials.
    raise RuntimeError(f"{command[0]} not ready (exit {process.poll()})")


def provision(stack, root, mysql, redis):
    sql = root / "mysql"
    cache = root / "redis"
    sql.mkdir()
    cache.mkdir()
    env = {"SystemRoot": os.environ["SystemRoot"], "TMP": str(root), "TEMP": str(root)}
    name = "lg" + secrets.token_hex(10)
    db_password, redis_password = secrets.token_hex(32), secrets.token_hex(32)
    mysql_port = port()
    server = [mysql, "--no-defaults", f"--basedir={mysql.parent.parent}",
              f"--datadir={sql / 'data'}", "--console", "--mysqlx=OFF",
              "--no-monitor", "--skip-name-resolve", "--skip-log-bin",
              "--secure-file-priv=NULL", "--bind-address=127.0.0.1",
              f"--port={mysql_port}", "--innodb-buffer-pool-size=64M"]
    subprocess.run([*server, "--initialize"], env=env, cwd=sql, timeout=90, check=True,
                   stdout=subprocess.DEVNULL, stderr=subprocess.STDOUT)
    # Executed by the newly initialized server itself, never by a client on a guessed port.
    init = sql / "init.sql"
    user = f"'{name}'@'127.0.0.1'"
    init.write_text(
        f"CREATE DATABASE {name};\n"
        f"CREATE USER {user} IDENTIFIED BY '{db_password}';\n"
        f"GRANT ALL ON {name}.* TO {user};\n"
        f"GRANT SELECT ON performance_schema.data_locks TO {user};\n"
        f"GRANT SELECT ON performance_schema.data_lock_waits TO {user};\n",
        encoding="ascii")
    serve(stack, [*server, f"--init-file={init}"], sql, env, b"ready for connections")
    init.unlink()

    redis_port = port()
    conf = cache / "redis.conf"
    conf.write_text(f"bind 127.0.0.1\nport {redis_port}\nrequirepass {redis_password}\n"
                    'dir .\nsave ""\nappendonly no\nloglevel notice\n', encoding="ascii")
    pid = serve(stack, [redis, "redis.conf"], cache, env, b"ready to accept connections")
    conf.unlink()
    print("Dedicated loopback servers ready", flush=True)
    return dict(env, LG_ROOT=str(root), LG_RUN=name, LG_REDIS_PID=str(pid),
                APP_ENV="testing", APP_KEY="base64:" + base64.b64encode(os.urandom(32)).decode(),
                APP_CONFIG_CACHE=str(root / "config.php"), LOG_CHANNEL="null",
                DB_CONNECTION="mysql", DB_HOST="127.0.0.1", DB_PORT=str(mysql_port),
                DB_DATABASE=name, DB_USERNAME=name, DB_PASSWORD=db_password,
                REDIS_HOST="127.0.0.1", REDIS_PORT=str(redis_port), REDIS_PASSWORD=redis_password,
                REDIS_DB="9", REDIS_PREFIX=name + ":", REDIS_QUEUE=name,
                REDIS_QUEUE_RETRY_AFTER="65", QUEUE_CONNECTION="redis",
                TELEGRAM_QUEUE_CONNECTION="redis", TELEGRAM_WEBHOOK_LIMITER_STORE="array",
                AI_DRIVER="demo", BILLING_DRIVER="demo", MAIL_MAILER="array",
                CACHE_STORE="array", SESSION_DRIVER="array")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--mysql", type=Path, default=r"C:\OSPanel\modules\MySQL-8.0\bin\mysqld.exe")
    parser.add_argument("--redis", type=Path, default=r"C:\OSPanel\modules\Redis\redis-server.exe")
    args = parser.parse_args()
    php = shutil.which("php")
    if os.name != "nt" or not php or not args.mysql.is_file() or not args.redis.is_file():
        parser.error("Requires Windows, php on PATH and local MySQL 8 and Redis server binaries")
    if not __debug__:
        parser.error("Run without -O so scenario assertions remain enabled")
    with tempfile.TemporaryDirectory(prefix="lg-telegram-") as directory, ExitStack() as stack:
        root = Path(directory)
        env = provision(stack, root, args.mysql.resolve(), args.redis.resolve())
        suite = Pipeline([php, str(HERE / "probe.php")], root, env)
        failures = suite.run()
    print("Stand removed")
    if failures:
        raise SystemExit("\n".join(failures))


if __name__ == "__main__":
    main()
