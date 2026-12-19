"""Exercise the native PHP extension against a disposable loopback TLS server."""

import os
from pathlib import Path
import socket
import ssl
import subprocess
import sys
import tempfile
from concurrent.futures import ThreadPoolExecutor


def serve(listener, context, reject_copy):
    connection, _ = listener.accept()
    commands = []
    with context.wrap_socket(connection, server_side=True) as client:
        def send(line):
            client.sendall((line + "\r\n").encode())

        send("* OK synthetic mailbox")
        for line in client.makefile("r"):
            tag, command = line.strip().split(" ", 1)
            op = command.split()[0].upper()
            commands.append(op if op == "LOGIN" else command.upper())
            if op == "CAPABILITY":
                send("* CAPABILITY IMAP4rev1")
            elif op in ("EXAMINE", "SELECT"):
                send("* FLAGS (\\Seen $Junk)")
                send("* 1 EXISTS")
                send("* 0 RECENT")
                send("* OK [UIDVALIDITY 17] valid")
                send("* OK [UIDNEXT 13] next")
                send("* OK [PERMANENTFLAGS (\\Seen $Junk)] flags")
                mode = "READ-ONLY" if op == "EXAMINE" else "READ-WRITE"
                send(f"{tag} OK [{mode}] done")
                continue
            elif op == "STATUS":
                send("* STATUS INBOX (MESSAGES 1 UIDVALIDITY 17)")
            elif "SEARCH" in command:
                send("* SEARCH 12")
            elif "FETCH" in command:
                if "ENVELOPE" not in command and ("HEADER" in command or "TEXT" in command):
                    part = "HEADER" if "HEADER" in command else "TEXT"
                    value = "Subject: Test\r\n\r\n" if part == "HEADER" else "offer"
                    send(f"* 1 FETCH (UID 12 BODY[{part}] {{{len(value)}}}\r\n{value})")
                else:
                    send('* 1 FETCH (UID 12 FLAGS () RFC822.SIZE 22 '
                         'INTERNALDATE "01-Jan-2024 00:00:00 +0000" '
                         'ENVELOPE (NIL "Test" NIL NIL NIL NIL NIL NIL NIL NIL))')
            elif "COPY" in command and reject_copy:
                send(f"{tag} NO synthetic refusal")
                continue
            elif op == "LOGOUT":
                send("* BYE bye")
                send(f"{tag} OK done")
                break
            send(f"{tag} OK done")
    return commands


def test(home, listener, worker):
    cert = home / "cert.pem"
    key = home / "key.pem"
    subprocess.run([
        "openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1",
        "-subj", "/CN=localhost", "-addext", "subjectAltName=DNS:localhost",
        "-keyout", key, "-out", cert
    ], stderr=subprocess.DEVNULL, check=True)
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.load_cert_chain(cert, key)
    listener.bind(("127.0.0.1", 0))
    listener.settimeout(10)
    listener.listen()
    port = listener.getsockname()[1]
    (home / "roundup.filter").write_text("Demo /INBOX > /Spam\nA: /offer/\nA")
    for dry, reject in [(True, False), (False, True), (False, False)]:
        (home / "roundup.ini").write_text(
            f"[COMMON]\nDRY_RUN={dry}\nMARK_JUNK=true\n[ACCOUNT]\n"
            f'Demo="imaps://localhost:{port} fixture placeholder"\n')
        future = worker.submit(serve, listener, context, reject)
        php = sys.argv[1:] or ["php"]
        run = subprocess.run(
            php + ["sources/roundup.php"], capture_output=True, text=True, timeout=10,
            env=dict(os.environ, ROUNDUP_HOME=str(home), SSL_CERT_FILE=str(cert)))
        commands = future.result()
        assert run.returncode == int(reject), run.stderr
        assert (home / "roundup.data").exists() == (not dry and not reject)
        assert not any("EXPUNGE" in cmd or "DELETED" in cmd for cmd in commands)
        assert any("BODY.PEEK[TEXT]" in cmd for cmd in commands)
        writes = [cmd for cmd in commands if "STORE" in cmd or "COPY" in cmd]
        if dry:
            assert "EXAMINE INBOX" in commands and not writes
            assert "Would copy" in run.stdout
        else:
            assert writes == ["UID STORE 12 +FLAGS ($JUNK)", "UID COPY 12 SPAM"]
            assert "UID SEARCH KEYWORD $JUNK" in commands
        if reject:
            assert "IMAP copy failed" in run.stderr and "synthetic refusal" not in run.stderr
    print("Loopback dry run, rejected copy and successful copy passed")


if __name__ == "__main__":
    os.umask(0o077)
    with tempfile.TemporaryDirectory() as tmp, socket.socket() as sock, ThreadPoolExecutor() as pool:
        test(Path(tmp), sock, pool)
