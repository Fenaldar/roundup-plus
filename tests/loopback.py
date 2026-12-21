"""Exercise the native PHP extension against a disposable loopback TLS server."""

import json
import os
import re
from pathlib import Path
import socket
import ssl
import subprocess
import sys
import tempfile
from concurrent.futures import ThreadPoolExecutor


def serve(listener, context, reject):
    connection, _ = listener.accept()
    commands = []
    with context.wrap_socket(connection, server_side=True) as client:
        def send(line):
            client.sendall((line + "\r\n").encode())

        send("* OK synthetic mailbox")
        stream = client.makefile("rb")
        for line in stream:
            tag, command = line.decode().strip().split(" ", 1)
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
                    send('* 1 FETCH (UID 12 FLAGS (\\Flagged \\Answered) RFC822.SIZE 22 '
                         'INTERNALDATE "01-Jan-2024 00:00:00 +0000" '
                         'ENVELOPE (NIL "Test" NIL NIL NIL NIL NIL NIL NIL NIL))')
            elif op == "APPEND":
                length = int(command.rsplit("{", 1)[1].rstrip("}"))
                send("+ ready")
                literal = stream.read(length)
                assert stream.read(2) == b"\r\n"
                assert literal == b"Subject: Test\r\nX-Spam-Flag: YES\r\n\r\noffer", literal
                if reject:
                    send(f"{tag} NO synthetic refusal")
                    continue
            elif "COPY" in command and reject:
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
    for dry, reject, header, junk in [
        (True, False, False, True), (False, True, False, True), (False, False, False, True),
        (True, False, True, True), (False, True, True, False), (False, False, True, False),
        (False, False, True, True)
    ]:
        (home / "roundup.data").unlink(missing_ok=True)
        (home / "roundup.ini").write_text(
            f"[COMMON]\nDRY_RUN={dry}\nMOVE_MESSAGES={dry and header}\n"
            f"MARK_JUNK={junk}\nMARK_SPAM_HEADER={header}\n[ACCOUNT]\n"
            f'Demo="imaps://localhost:{port} fixture placeholder"\n')
        future = worker.submit(serve, listener, context, reject)
        php = sys.argv[1:] or ["php"]
        run = subprocess.run(
            php + ["sources/roundup.php"], capture_output=True, text=True, timeout=10,
            env=dict(os.environ, ROUNDUP_HOME=str(home), SSL_CERT_FILE=str(cert)))
        commands = future.result()
        assert run.returncode == int(reject), run.stderr
        assert (home / "roundup.data").exists() == (not dry)
        if reject:
            saved = json.loads((home / "roundup.data").read_text())
            cursor = next(iter(saved.values()))
            assert cursor["uid"] == 0 and cursor["pending"]["copy"]
        assert not any("EXPUNGE" in cmd or "DELETED" in cmd for cmd in commands)
        assert any("BODY.PEEK[TEXT]" in cmd for cmd in commands)
        writes = [cmd for cmd in commands if "STORE" in cmd or "COPY" in cmd or "APPEND" in cmd]
        if dry:
            assert "EXAMINE INBOX" in commands and not writes
            assert ("Would move" if header else "Would copy") in run.stdout
        elif header:
            assert writes[:-1] == (["UID STORE 12 +FLAGS ($JUNK)"] if junk else []), writes
            append = writes[-1]
            assert append.startswith("APPEND SPAM "), append
            # c-client can space-pad a single-digit day in IMAP date-time.
            assert re.search(r'"[ 0]1-JAN-2024 00:00:00 \+0000"', append), append
            assert "\\FLAGGED" in append and "\\ANSWERED" in append and "\\SEEN" not in append
            assert ("$JUNK" in append) == junk
        else:
            assert writes == ["UID STORE 12 +FLAGS ($JUNK)", "UID COPY 12 SPAM"]
            assert "UID SEARCH KEYWORD $JUNK" in commands
        if reject:
            operation = "append" if header else "copy"
            assert f"IMAP {operation} failed" in run.stderr and "synthetic refusal" not in run.stderr
    print("Seven loopback scenarios passed, including rejected and successful COPY and APPEND")


if __name__ == "__main__":
    os.umask(0o077)
    with tempfile.TemporaryDirectory() as tmp, socket.socket() as sock, ThreadPoolExecutor() as pool:
        test(Path(tmp), sock, pool)
