# 청첩장 인쇄면과 봉랍 무늬
from PIL import Image, ImageDraw, ImageFont, ImageFilter
import urllib.request, os
for f, u in (('batang.ttf', 'gowunbatang/GowunBatang-Regular.ttf'), ('batangb.ttf', 'gowunbatang/GowunBatang-Bold.ttf')):
    if not os.path.exists('fonts/' + f): urllib.request.urlretrieve('https://raw.githubusercontent.com/google/fonts/main/ofl/' + u, 'fonts/' + f)
F = lambda n, s: ImageFont.truetype('fonts/' + n, s); W, H = 2800, 1960
im = Image.new('L', (W, H), 255); d = ImageDraw.Draw(im); t = lambda y, s, n, f='batangb.ttf': d.text((W / 2, y), s, font=F(f, n), fill=0, anchor='mm')
t(420, '바다가 보이는 귤밭에서', 92); t(800, '서윤   도현', 330); t(1230, '2027년 5월 15일 토요일 오후 1시', 104); t(1420, '제주 서귀포', 92); d.rectangle((W / 2 - 60, 1010, W / 2 + 60, 1015), fill=0); im.save('assets/card.png')
s = Image.new('L', (1024, 1024), 128); d = ImageDraw.Draw(s); d.ellipse((130, 130, 894, 894), fill=70); d.ellipse((150, 150, 874, 874), fill=88); d.text((512, 500), '윤현', font=F('batangb.ttf', 330), fill=200, anchor='mm'); s.filter(ImageFilter.GaussianBlur(7)).save('assets/seal.png')
