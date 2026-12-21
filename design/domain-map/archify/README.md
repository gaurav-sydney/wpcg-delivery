# Archify view of the domain map

`wpcg-ddd.architecture.json` is an Archify (github.com/tt-a1i/archify, Apache-2.0, v3.4) architecture candidate written
by hand from `../DOMAIN-MAP.md`. Archify cannot read PHP, so it was used in description mode: the map is the source,
not the code. Dashed arrows labelled LEAK are the bypasses listed in the map.

Regenerate the HTML (Archify cloned anywhere outside this repo; nothing is installed here or on the VPS):

```bash
node <archify>/archify/bin/archify.mjs finalize architecture wpcg-ddd.architecture.json wpcg-ddd.html --quality showcase --json
```

Validate, deliver and check gates passed on 22 Dec 2026; the browser check did not run (no Chrome in the cloud
workspace). The generated HTML (about 1.2 MB) is not checked in.
