"""Local PSL snapshot including private suffixes. No implicit company trust."""
import re
from functools import lru_cache
from pathlib import Path

SHARED = set("""gmail.com googlemail.com outlook.com outlook.de hotmail.com live.com msn.com
gmx.de gmx.net gmx.com web.de yahoo.com yahoo.de icloud.com me.com proton.me protonmail.com
t-online.de freenet.de mail.com aol.com salesforce.com force.com amazonses.com amazonaws.com
sendgrid.net sendgrid.com mailchimp.com mandrillapp.com mailgun.org onmicrosoft.com
brevo.com postmarkapp.com sparkpostmail.com hubspotemail.net""".split())


@lru_cache(maxsize=1)
def rules():
    return {line.encode("idna").decode().lower()
            for line in Path(__file__).with_name("public_suffix_list.dat").read_text("utf8").splitlines()
            if line and not line.startswith("//")}


@lru_cache(maxsize=8192)
def registered(domain):
    if len(domain)>253 or not re.fullmatch(r"[a-z0-9.-]+",domain):
        return ""
    labels = domain.split(".")
    if labels[-1].isdigit() or any(not x or len(x)>63 or x.startswith("-") or x.endswith("-") for x in labels):
        return ""
    suffixes = rules()
    for i in range(len(labels)):
        tail = ".".join(labels[i:])
        if "!"+tail in suffixes:
            return tail
        if tail in suffixes or "*."+".".join(labels[i+1:]) in suffixes or i==len(labels)-1:
            return ".".join(labels[i-1:]) if i else ""
    return ""


def company(domain, permitted):
    return (domain in permitted and bool(registered(domain))
            and not any(domain==x or domain.endswith("."+x) for x in SHARED))
