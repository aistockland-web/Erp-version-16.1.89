#!/usr/bin/env python3
"""Repository-wide secret scan (tracked files at HEAD plus full git history).

Gate E8 (NIST SSDF PS.1, OWASP ASVS V2/V6). Complements the plugin-only scan in run_gates.py.
A scanner failure is a gate failure; it is never read as "no findings". Matches are reported by file and pattern
name only, never by value. Reviewed false positives go in secret_scan_allowlist.json with a reason.

Usage: repo_secret_scan.py [repo-dir]
"""
import json
import os
import re
import subprocess
import sys

PATTERNS = {
    "aws-access-key": r"AKIA[0-9A-Z]{16}",
    "private-key-block": r"-----BEGIN (RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----",
    "github-classic-token": r"gh[pousr]_[A-Za-z0-9]{36,}",
    "github-fine-grained-token": r"github_pat_[A-Za-z0-9_]{40,}",
    "slack-token": r"xox[baprs]-[A-Za-z0-9-]{10,}",
    "openai-style-key": r"sk-[A-Za-z0-9]{32,}",
    "google-api-key": r"AIza[0-9A-Za-z_-]{35}",
    "gitbook-token": r"gb_api_[A-Za-z0-9]{20,}",
}

repo = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else ".")
here = os.path.dirname(os.path.abspath(__file__))
allow_path = os.path.join(here, "secret_scan_allowlist.json")
allow = []
if os.path.isfile(allow_path):
    allow = json.load(open(allow_path, encoding="utf-8")).get("allow", [])


def git(*args):
    r = subprocess.run(["git", "-C", repo, *args], capture_output=True, text=True, errors="ignore")
    if r.returncode not in (0, 1):
        print("git failed: " + " ".join(args) + ": " + r.stderr[:200], file=sys.stderr)
        sys.exit(2)
    return r.stdout


def allowed(kind, where):
    return any(a.get("pattern") == kind and where.startswith(a.get("path", "\0")) for a in allow)


hits = []
combined = "(" + "|".join(PATTERNS.values()) + ")"
names = {k: re.compile(v) for k, v in PATTERNS.items()}

# 1. tracked files at HEAD (git grep skips binaries with -I)
out = git("grep", "-I", "-l", "-E", combined, "HEAD")
for line in out.splitlines():
    path = line.split(":", 1)[1] if ":" in line else line
    text = git("show", "HEAD:" + path)
    for kind, rx in names.items():
        if rx.search(text) and not allowed(kind, path):
            hits.append(("HEAD", path, kind))

# 2. history: pickaxe by regex; reports commit + pattern, never the value
for kind, pat in PATTERNS.items():
    log = git("log", "--all", "-G", pat, "--format=%H", "--", ".")
    for sha in log.split():
        if not allowed(kind, "history:" + sha):
            hits.append((sha[:12], "(history)", kind))

for where, path, kind in hits:
    print("SECRET-PATTERN %s in %s at %s" % (kind, path, where))
if hits:
    print("FAIL repository secret scan: %d finding(s). Rotate any real credential first, then remove or allowlist with a reason." % len(hits))
    sys.exit(1)
print("PASS repository secret scan (HEAD + history), %d patterns" % len(PATTERNS))
