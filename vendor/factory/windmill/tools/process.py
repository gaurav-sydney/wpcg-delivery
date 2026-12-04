#!/usr/bin/env python3
import subprocess,sys
from pathlib import Path

def call(tool,arg):
    return subprocess.run([sys.executable,str(Path(__file__).with_name(tool)),arg]).returncode

def main():
    if len(sys.argv)!=3 or sys.argv[1] not in {"validate","test","deploy-test"}:
        print("usage: process.py validate|test|deploy-test <flow-dir>"); return 2
    action,arg=sys.argv[1:]
    if action=="validate": return call("validate.py",arg)
    if action=="test": return call("test.py",arg)
    # Deploy first so remote execution tests always exercise the just-validated revision.
    for t in ["validate.py","deploy.py","test.py"]:
        rc=call(t,arg)
        if rc:return rc
    print("PROCESS_PASS")
    return 0
if __name__=="__main__": raise SystemExit(main())
