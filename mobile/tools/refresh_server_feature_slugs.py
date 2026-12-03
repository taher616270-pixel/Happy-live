#!/usr/bin/env python3
"""Rewrites test/features/room_pk/fixtures/server_feature_slugs.txt from the server's Modules/*/feature.json (every feature the server can
send under `features.<slug>`, the catalogued ones and the closed ones alike: `feature:catalogue` lists only the first-party catalogue).

  python tools/refresh_server_feature_slugs.py <server repo>      e.g. E:/New projects/MeowLive_new/_wt/int-final-srv
"""
import glob, json, sys
from pathlib import Path

repo = Path(sys.argv[1])
slugs = set()
for p in glob.glob(str(repo / "Modules" / "*" / "feature.json")):
    slugs.add(json.loads(Path(p).read_text(encoding="utf-8"))["slug"])
out = Path(__file__).resolve().parent.parent / "test" / "features" / "room_pk" / "fixtures" / "server_feature_slugs.txt"
out.write_text(
    "# Generated: python tools/refresh_server_feature_slugs.py <server repo>  (slugs of Modules/*/feature.json). Do not edit by hand.\n"
    + "".join(s + "\n" for s in sorted(slugs)),
    encoding="utf-8", newline="\n",
)
print(f"{len(slugs)} slugs written to {out}")
