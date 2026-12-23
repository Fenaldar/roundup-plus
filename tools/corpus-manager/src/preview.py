"""Passive, bounded display metadata. No renderer or resolver."""
import hashlib
import re
from email import policy
from email.parser import BytesParser
from email.utils import parseaddr, parsedate_to_datetime
from html.parser import HTMLParser
from multiprocessing import get_context


def clean(s):
    return re.sub(r"[\x00-\x08\x0b-\x1f\u202a-\u202e\u2066-\u2069]", "�",
                  str(s).replace("\r", "").encode("utf8", "replace").decode())


class Passive(HTMLParser):
    def __init__(self):
        super().__init__()
        self.hidden = 0
        self.text = []
        self.links = []
        self.anchor = None
        self.cids = set()
        self.extra = set()

    def handle_starttag(self, tag, attrs):
        if tag in ("script", "style", "head"):
            self.hidden += 1
        elif tag == "img":
            src = dict(attrs).get("src") or ""
            if src.startswith("cid:"):
                self.cids.add(src[4:])
        elif tag == "a":
            href = dict(attrs).get("href") or ""
            if len(self.links)>=100 or len(href)>1024:
                self.extra.add("LIMIT")
            else:
                self.links.append(href)
            if self.anchor or sum(k=="href" for k,v in attrs)>1:
                self.extra.add("MIME_ERROR")
            self.anchor = (href,len(self.text))
        elif tag in ("br", "p", "div", "li", "tr"):
            self.text.append("\n")

    def handle_endtag(self, tag):
        if tag in ("script", "style", "head"):
            self.hidden = max(0, self.hidden-1)
        if tag=="a" and self.anchor:
            from urllib.parse import urlsplit
            from findings import host
            href,start = self.anchor
            self.anchor = None
            visible = "".join(self.text[start:]).strip()
            for shown in re.findall(r"(?i)(?:https?://)?(?:[\w-]+\.)+[a-z]{2,}",visible):
                try:
                    if host(shown.split("//")[-1])!=host(urlsplit(href).hostname or ""):
                        self.extra.add("LINK_MASK")
                except ValueError:
                    self.extra.add("LINK_INVALID")

    def handle_data(self, data):
        if not self.hidden:
            self.text.append(data)


def key(value):
    return hashlib.sha256(value.encode()).hexdigest()[:16] if value else ""


def parse(raw, analyze=False):
    sep = re.search(rb"\r?\n\r?\n", raw[:262144])
    if not sep or raw[:sep.end()].count(b"\n") > 2000:
        raise ValueError()
    if len(re.findall(rb"(?im)^(?:content-type:|--[^\r\n]{1,80}\r?$)", raw)) > 650:
        raise ValueError()
    msg = BytesParser(policy=policy.default).parsebytes(raw)

    def header(field):
        return " | ".join(clean(x)[:2048] for x in msg.get_all(field, []))[:4096]

    sender, subject = header("From"), header("Subject")
    name, address = parseaddr(sender) if len(msg.get_all("From", [])) == 1 else ("", "")
    domain = address.rpartition("@")[2].lower() if "@" in address else ""
    try:
        domain = domain.encode("idna").decode("ascii").lower()
        display = domain.encode().decode("idna")
    except UnicodeError:
        display = "ungültig"
    date = header("Date")
    try:
        date = parsedate_to_datetime(date).isoformat(" ")
    except (ValueError, TypeError, OverflowError):
        pass
    parts, files, links = [], [], []
    complete = True
    kinds = []
    cids,extra = set(),set()
    stack = [(msg, 0)]
    count = 0
    while stack:
        part, depth = stack.pop()
        complete &= not bool(part.defects)
        count += 1
        if depth > 16 or count > 200:
            raise ValueError()
        kind = part.get_content_type()
        kinds.append((depth,kind[:128]))
        if part.get_filename() or part.is_attachment() or part.get_content_maintype() not in ("text", "multipart"):
            files.append(f"{clean(part.get_filename() or 'ohne Namen')[:256]} · {clean(kind)[:128]}")
        elif part.is_multipart():
            stack.extend((p, depth+1) for p in reversed(list(part.iter_parts())))
        elif kind in ("text/plain", "text/html"):
            payload = part.get_payload(decode=True) or b""
            if len(payload)>131072:
                extra.add("LIMIT")
                payload = payload[:131072]
            try:
                content = payload.decode(part.get_content_charset() or "utf8", "replace")
            except (LookupError, UnicodeError, ValueError):
                extra.add("FORMAT")
                content = payload.decode("utf8", "replace")
            if kind == "text/html":
                html = Passive()
                html.feed(content)
                content = "".join(html.text)
                links.extend(html.links)
                extra.update(html.extra)
                if html.anchor:
                    extra.add("MIME_ERROR")
                cids.update(html.cids)
            parts.append(clean(content))
        complete &= not bool(part.defects)
    body = "\n".join(parts)[:65536]
    links.extend(re.findall(r'https?://[^\s<>"]{1,1024}', body, re.I))
    ids = re.findall(r"<[^<>]+>", header("References") or header("In-Reply-To") or header("Message-ID"))
    topic = re.sub(r"^(?:(?:re|aw|fwd|wg):\s*)+", "", subject.casefold()).strip()
    normalized = re.sub(r"\d+", "#", " ".join(body.casefold().split()))
    auth = "\n".join(f"{h}   {header(h)}" for h in ("Authentication-Results", "Received-SPF", "DKIM-Signature"))
    detail = (f"Von   {sender or 'fehlt'}\nDomain   {domain}  {display}\nAn   {header('To')}\n"
              f"Betreff   {subject}\nDatum   {date}\nReply-To   {header('Reply-To')}\n"
              f"Return-Path   {header('Return-Path')}\n\n{body}\n\nLINKS · nur Text\n"
              + "\n".join(dict.fromkeys(links))[:8192] + "\n\nANHÄNGE\n" + "\n".join(files)
              + "\n\nAUTHENTIFIZIERUNG · ungeprüft\n" + auth)
    result = dict(name=name or sender, address=address, domain=domain, subject=subject, date=date,
                attachments=len(files), detail=clean(detail), valid=int(complete and bool(msg.keys())),
                campaign=key(domain+" "+re.sub(r"\d+", "#", topic)) if domain and topic else "",
                edition=key(address+topic) if address and topic else "",
                thread=key(ids[0] if ids else ""), similar=key(normalized) if len(normalized)>30 else "")
    if analyze:
        from patterns import features
        from findings import extract
        legacy = features(msg, header, body, links, files, kinds, domain, complete)
        if any(len(x)>=1024 for x in links):
            extra.add("LIMIT")
        result["features"] = extract(msg,header,body,links,files,domain,legacy,cids,extra)
    return result


class Analyzer:
    """A stuck MIME parser can be terminated independently."""
    pool = None

    def __enter__(self):
        return self

    def __exit__(self, *exc):
        if self.pool:
            self.pool.terminate()
            self.pool.join()
            self.pool = None

    def inspect(self, raw, analyze=False):
        if not self.pool:
            self.pool = get_context("spawn").Pool(1, maxtasksperchild=1000)
        try:
            return self.pool.apply_async(parse, (raw,analyze)).get(6)
        except Exception:
            self.__exit__()
            return dict(valid=0, detail="Vorschau nicht möglich. Für Benchmark gesperrt.")
