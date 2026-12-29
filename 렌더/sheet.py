"""여러 장면을 한 장에 모아 본다: python sheet.py 저장이름 칸너비 줄당개수 폴더/번호 ..."""
import os, sys
from PIL import Image
H = os.path.dirname(os.path.abspath(__file__)); to, w, n = sys.argv[1], int(sys.argv[2]), int(sys.argv[3]); I = [Image.open(p if os.path.exists(p) else f'{H}/out/{p}.png').convert('RGB') for p in sys.argv[4:]]; h = max(round(i.height * w / i.width) for i in I)
s = Image.new('RGB', (w * n, h * -(-len(I) // n)))
for k, i in enumerate(I): s.paste(i.resize((w, round(i.height * w / i.width))), (k % n * w, k // n * h))
s.save(f'{H}/{to}.jpg', quality=88)
