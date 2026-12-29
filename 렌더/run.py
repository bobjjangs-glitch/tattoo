"""순서대로 받아서 렌더한다: python run.py 장면[:인자,인자] ..."""
import subprocess as sp, sys, os
os.chdir(os.path.dirname(os.path.abspath(__file__)))
for job in sys.argv[1:]:
    n, _, a = job.partition(':'); print('START', job, flush=True)
    r = sp.run([sys.executable, n + '.py', *[x for x in a.split('+') if x]], stdout=sp.PIPE, stderr=sp.STDOUT, text=True, encoding='utf-8', errors='replace'); print('\n'.join(l for l in r.stdout.splitlines() if l.startswith('FRAME') or l.endswith('KB') or 'Error' in l and 'library' not in l), 'EXIT', r.returncode, flush=True)
print('ALLDONE', flush=True)
