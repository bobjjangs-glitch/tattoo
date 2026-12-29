"""먼저 돌고 있는 렌더(프로세스 번호)가 끝나면 이어서 렌더한다: python next.py 번호 장면 ..."""
import sys, ctypes, subprocess
h = ctypes.windll.kernel32.OpenProcess(0x00100000, False, int(sys.argv[1]))
if h: ctypes.windll.kernel32.WaitForSingleObject(h, 0xFFFFFFFF)
subprocess.run([sys.executable, 'run.py', *sys.argv[2:]])
