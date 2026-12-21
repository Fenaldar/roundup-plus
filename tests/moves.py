"""Synthetic IMAPS move and recovery tests. No external accounts."""
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import socket
import ssl
import subprocess
import sys
import tempfile

HEAD = b'Subject: offer\r\nContent-Type: multipart/mixed; boundary="x"\r\nX-Spam-Flag: NO\r\n\r\n'
RAW = HEAD + (b'--x\r\nContent-Disposition: attachment; filename=a\r\n'
              b'Content-Transfer-Encoding: base64\r\n\r\nAAEC/w==\r\n--x--\r\n')
DATE = '" 1-Jan-2024 00:00:00 +0000"'


class Server:
    def __init__(self, fault, spam=True, seen=False, junk=False):
        self.fault = fault
        self.spam = spam
        self.junk = junk
        self.flags = r'\Flagged custom' + (r' \Seen' if seen else '')
        self.dest = None
        self.source = True
        self.deleted = False
        self.writes = self.stores = self.expunges = 0

    def serve(self, listener, context):
        sock, _ = listener.accept()
        with context.wrap_socket(sock, server_side=True) as client:
            client.settimeout(8)
            client.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)
            stream = client.makefile("rb")

            def send(line):
                client.sendall(line.encode() + b"\r\n")

            send("* OK synthetic")
            inbox = None
            for line in stream:
                tag, cmd = line.decode().strip().split(" ", 1)
                ok = f"{tag} OK done"
                if cmd.startswith("LOGIN "):
                    pass
                elif cmd == "CAPABILITY":
                    caps = "IMAP4rev1 MOVE UIDPLUS CONDSTORE"
                    if self.fault in ("uidplus", "condstore"):
                        caps = caps.replace(self.fault.upper(), "")
                    send("* CAPABILITY " + caps)
                elif cmd in ('SELECT "INBOX" (CONDSTORE)', 'EXAMINE "Spam" (CONDSTORE)'):
                    inbox = cmd.startswith("SELECT")
                    # UID 4 in INBOX is already deleted and must never be expunged.
                    send(f"* {1 + int(self.source) if inbox else int(bool(self.dest))} EXISTS")
                    validity = 17 if inbox else 22
                    if self.dest and self.fault == ("source-reset" if inbox else "dest-reset"):
                        validity += 1
                    send(f"* OK [UIDVALIDITY {validity}] valid")
                    next_uid = 31 + int(bool(self.dest)) * (2 if self.fault == "duplicate" else 1)
                    send(f"* OK [UIDNEXT {13 if inbox else next_uid}] next")
                    send("* OK [HIGHESTMODSEQ 99] seq")
                    if self.fault == "nomodseq":
                        send("* OK [NOMODSEQ] disabled")
                    if inbox:
                        ok = f"{tag} OK [READ-WRITE] selected"
                elif cmd == "UID SEARCH UNDELETED":
                    assert inbox
                    send("* SEARCH" + (" 12" if self.source and not self.deleted else ""))
                elif cmd == "UID SEARCH UID 12":
                    assert inbox
                    send("* SEARCH" + (" 12" if self.source else ""))
                elif cmd == "UID SEARCH UID 31:31":
                    assert not inbox and self.dest
                    send("* SEARCH 31")
                elif cmd == "UID SEARCH UID 31:32":
                    assert not inbox and self.fault == "duplicate"
                    send("* SEARCH 31 32")
                elif cmd.startswith("UID FETCH "):
                    uid = int(cmd.split()[2])
                    assert uid == (12 if inbox else 31) or (not inbox and self.fault == "duplicate" and uid == 32)
                    assert cmd.startswith(f"UID FETCH {uid} ") and "BODY.PEEK[" in cmd
                    part = "HEADER" if "[HEADER]" in cmd else ""
                    flags = self.flags
                    if inbox:
                        assert self.source
                        raw = HEAD if part else RAW
                        if self.deleted:
                            flags += r" \Deleted"
                        if self.dest and self.fault == "changed":
                            flags += r" \Answered"
                    else:
                        assert self.dest and not part
                        raw = self.dest
                        if self.fault == "bad-body":
                            raw = raw[:-1] + b"!"
                        if self.junk:
                            flags += " $Junk"
                        if self.fault == "bad-flags":
                            flags += r" \Seen"
                    size = len(RAW) if inbox else len(raw)
                    if self.fault == "oversized":
                        send("* 2 FETCH (UID 12 BODY[HEADER] {999999999}")
                        return
                    extra = "UID 13 " if self.fault == "duplicate-field" else ""
                    if self.fault == "overflow":
                        extra = "MODSEQ (18446744073709551616) "
                    seq = (22 if self.fault == "reflag" else 21) if self.deleted else 20
                    send(f"* {2 if inbox else 1} FETCH (UID {uid} {extra}FLAGS ({flags}) "
                         f"MODSEQ ({seq}) INTERNALDATE {DATE} "
                         f"RFC822.SIZE {size} BODY[{part}] {{{len(raw)}}}")
                    client.sendall(raw + b")\r\n")
                elif cmd.startswith("APPEND "):
                    assert inbox and (self.spam or self.junk) and not self.dest
                    assert cmd.startswith('APPEND "Spam" (') and DATE in cmd
                    expected = self.flags.lower().split() + (["$junk"] if self.junk else [])
                    assert sorted(cmd.split("(")[1].split(")")[0].split()) == sorted(expected)
                    send("+ ready")
                    data = stream.read(int(cmd.split("{")[1][:-1]))
                    assert stream.read(2) == b"\r\n"
                    assert data == (RAW.replace(b"Flag: NO", b"Flag: YES") if self.spam else RAW)
                    if self.fault == "reject":
                        send(f"{tag} NO refused")
                        continue
                    self.dest = data
                    self.writes += 1
                    if self.fault == "vanished":
                        self.source = False
                    if self.fault in ("lost-append", "duplicate"):
                        return
                    ok = f"{tag} OK [APPENDUID 22 31] done"
                elif cmd == 'UID COPY 12 "Spam"':
                    assert inbox and not self.spam and not self.junk and not self.dest
                    self.dest = RAW
                    self.writes += 1
                    ok = f"{tag} OK [COPYUID 22 12 31] done"
                elif cmd == r"UID STORE 12 (UNCHANGEDSINCE 20) +FLAGS (\Deleted)":
                    assert inbox and self.dest and self.source
                    self.stores += 1
                    if self.fault == "external-delete":
                        self.deleted = True
                        ok = f"{tag} OK [MODIFIED 12] conflict"
                    elif self.fault == "modified":
                        ok = f"{tag} OK [MODIFIED 12] conflict"
                    else:
                        self.deleted = True
                        send(r"* 2 FETCH (MODSEQ (21) UID 12 FLAGS (\Flagged custom \Deleted))")
                        if self.fault == "lost-store":
                            return
                elif cmd == "UID EXPUNGE 12":
                    assert inbox and self.deleted and self.dest
                    self.expunges += 1
                    if self.fault == "expunge":
                        send(f"{tag} NO refused")
                        continue
                    if self.fault != "noop":
                        self.source = False
                        if self.fault == "lost-expunge":
                            return
                        send("* 2 EXPUNGE")
                else:
                    raise AssertionError(cmd)
                send(ok)


def test(home, listener, pool):
    cert, key = home / "cert.pem", home / "key.pem"
    subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1",
                    "-subj", "/CN=localhost", "-addext", "subjectAltName=DNS:localhost",
                    "-keyout", key, "-out", cert], stderr=subprocess.DEVNULL, check=True)
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.load_cert_chain(cert, key)
    listener.bind(("127.0.0.1", 0))
    listener.settimeout(10)
    listener.listen()
    port = listener.getsockname()[1]
    (home / "roundup.filter").write_text("Demo /INBOX > /Spam\nA: /offer/\nA")
    state = home / "roundup.data"

    def run(server, success):
        (home / "roundup.ini").write_text(
            f"[COMMON]\nDRY_RUN=false\nMOVE_MESSAGES=true\nOVERSIZE=0\n"
            f"MARK_SPAM_HEADER={server.spam}\nMARK_JUNK={server.junk}\n[ACCOUNT]\n"
            f'Demo="imaps://localhost:{port} fixture placeholder"\n')
        future = pool.submit(server.serve, listener, context)
        result = subprocess.run((sys.argv[1:] or ["php"]) + ["sources/roundup.php"],
                                capture_output=True, text=True, timeout=12,
                                env=dict(os.environ, ROUNDUP_HOME=str(home), SSL_CERT_FILE=str(cert)))
        future.result()
        assert result.returncode == int(not success), (server.fault, result.stderr)
        saved = json.loads(state.read_text()) if state.exists() else {}
        cursor = next(iter(saved.values())) if saved else {}
        if success:
            assert cursor == {"validity": 17, "uid": 12}, cursor
            assert not server.source and server.writes == 1
        else:
            assert cursor.get("uid", 0) == 0
            assert ("pending" in cursor) == bool(server.dest)
            assert server.source or server.fault in ("lost-expunge", "vanished")

    # Trust the issuing cert but connect with an identity absent from the SAN.
    def wrong_name():
        sock, _ = listener.accept()
        try:
            with context.wrap_socket(sock, server_side=True) as client:
                client.settimeout(5)
                client.sendall(b"* OK synthetic\r\n")
                assert not client.recv(1024), "Client sent data to the wrong host"
        except (ssl.SSLError, ConnectionResetError, BrokenPipeError):
            pass

    (home / "roundup.ini").write_text(
        f'[COMMON]\nDRY_RUN=false\nMOVE_MESSAGES=true\n[ACCOUNT]\n'
        f'Demo="imaps://127.0.0.1:{port} fixture placeholder"\n')
    future = pool.submit(wrong_name)
    result = subprocess.run((sys.argv[1:] or ["php"]) + ["sources/roundup.php"],
                            capture_output=True, text=True, timeout=12,
                            env=dict(os.environ, ROUNDUP_HOME=str(home), SSL_CERT_FILE=str(cert)))
    future.result()
    assert result.returncode == 1 and "TLS validation failed" in result.stderr
    assert "placeholder" not in result.stderr + result.stdout and not state.exists()

    for spam, seen, junk in [(False, True, False), (True, False, False),
                             (True, True, True), (False, False, True)]:
        state.unlink(missing_ok=True)
        run(Server("", spam, seen, junk), True)
    for fault in ["uidplus", "condstore", "reject", "bad-body", "bad-flags", "changed",
                  "source-reset", "dest-reset", "modified", "lost-append", "expunge", "noop",
                  "lost-expunge", "duplicate", "vanished", "lost-store", "external-delete", "reflag",
                  "nomodseq", "duplicate-field", "overflow", "oversized"]:
        state.unlink(missing_ok=True)
        server = Server(fault)
        run(server, False)
        if fault in ("uidplus", "condstore", "reject"):
            assert not server.writes
        if fault not in ("expunge", "noop", "lost-expunge", "lost-store", "external-delete", "reflag"):
            assert not server.expunges and not server.deleted
        if fault in ("duplicate", "vanished", "lost-store", "lost-append", "external-delete", "reflag"):
            run(server, False)
            assert server.writes == 1 and not server.expunges
            assert server.stores == int(fault in ("external-delete", "lost-store", "reflag"))
        if fault in ("expunge", "noop", "lost-expunge", "reject", "bad-body"):
            server.fault = ""
            run(server, True)
            assert server.stores == 1
    print("27 TLS move scenarios passed, with five successful retries and six blocked retries")


if __name__ == "__main__":
    os.umask(0o077)
    with tempfile.TemporaryDirectory() as tmp, socket.socket() as sock, ThreadPoolExecutor() as pool:
        test(Path(tmp), sock, pool)
