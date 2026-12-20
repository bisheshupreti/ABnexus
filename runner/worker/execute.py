"""Runs inside one disposable, restricted Linux container. Never run student code on the host."""
import json
import math
import os
from pathlib import Path
import resource
import signal
import subprocess
import sys
import tempfile
import time

MAX_OUTPUT = 16384

def limits():
    resource.setrlimit(resource.RLIMIT_CPU, (3, 4))
    resource.setrlimit(resource.RLIMIT_AS, (256*1024*1024, 256*1024*1024))
    resource.setrlimit(resource.RLIMIT_FSIZE, (4*1024*1024, 4*1024*1024))
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))

def command(args, stdin, timeout, directory):
    with tempfile.TemporaryFile(dir=directory) as stdout, tempfile.TemporaryFile(dir=directory) as stderr:
        proc = subprocess.Popen(args, stdin=subprocess.PIPE, stdout=stdout, stderr=stderr,
                                cwd=directory, env={'PATH':'/usr/local/bin:/usr/bin:/bin','HOME':directory,'TMPDIR':directory,'LANG':'C.UTF-8'}, preexec_fn=limits, start_new_session=True)
        timed_out = False
        try:
            proc.communicate(stdin.encode(), timeout=timeout)
        except subprocess.TimeoutExpired:
            timed_out = True
        finally:
            # Also terminate descendants which outlive the submitted main process.
            try: os.killpg(proc.pid, signal.SIGKILL)
            except ProcessLookupError: pass
            proc.wait(timeout=2)
        stdout.seek(0); stderr.seek(0)
        out = stdout.read(MAX_OUTPUT+1); err = stderr.read(MAX_OUTPUT+1)
        exceeded = len(out)>MAX_OUTPUT or len(err)>MAX_OUTPUT
        return proc.returncode, timed_out, exceeded, out[:MAX_OUTPUT].decode('utf-8','replace'), err[:MAX_OUTPUT].decode('utf-8','replace')

def execute(request):
    started=time.monotonic()
    def result(status,out='',err=''):
        return {'status':status,'stdout':out,'stderr':err,'time_ms':round((time.monotonic()-started)*1000)}
    code=request.get('code'); stdin=request.get('stdin',''); lang=request.get('language')
    if lang not in ('Python','C') or not isinstance(code,str) or not code.strip() or len(code.encode())>32000 or not isinstance(stdin,str) or len(stdin.encode())>4096:
        return result('REJECTED',err='Invalid source or input size.')
    with tempfile.TemporaryDirectory(prefix='job-',dir='/work') as directory:
        path=Path(directory)
        if lang=='C':
            (path/'main.c').write_text(code,encoding='utf-8')
            status,timed,over,out,err=command(['/usr/bin/gcc','-std=c17','-O1','-Wall','-Wextra','main.c','-lm','-o','program'], '', 6, directory)
            if timed:return result('TIMEOUT',out,'Compilation exceeded 6 seconds.\n'+err)
            if status!=0 or over:return result('COMPILE_ERROR',out,err+('\nCompiler output limit exceeded.' if over else ''))
            args=[str(path/'program')]
        else:
            (path/'main.py').write_text(code,encoding='utf-8')
            args=[sys.executable,'-I','-B',str(path/'main.py')]
        status,timed,over,out,err=command(args,stdin,3,directory)
        if timed or status in (-signal.SIGXCPU,-signal.SIGKILL):return result('TIMEOUT',out,'Execution time or resource limit exceeded.\n'+err)
        if over:return result('RUNTIME_ERROR',out,err+'\nOutput limit exceeded (16 KB per stream).')
        if status!=0:return result('RUNTIME_ERROR',out,err+f'\nProgram exited with status {status}.')
        return result('COMPLETED',out,err)

if __name__=='__main__':
    try:
        raw=sys.stdin.buffer.read(65537)
        if len(raw)>65536:raise ValueError('Request too large')
        request=json.loads(raw)
        if not isinstance(request,dict):raise ValueError('Expected an object')
        response=execute(request)
    except Exception:
        response={'status':'REJECTED','stdout':'','stderr':'The execution request could not be processed.','time_ms':0}
    sys.stdout.write(json.dumps(response,allow_nan=False))
