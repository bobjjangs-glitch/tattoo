# 캔 인쇄면: 색 잉크 + 알루미늄이 드러나는 글자(알파 0)
from PIL import Image, ImageDraw, ImageFont
import sys, glob
W, H = 4096, 2260
F = lambda n, s: ImageFont.truetype(f'fonts/{n}', s)
def label(key, ko, en, ink, deep):
    im = Image.new('RGBA', (W, H), (*ink, 255)); d = ImageDraw.Draw(im)
    d.rectangle((0, H - 250, W, H), fill=(*deep, 255)); d.rectangle((0, H - 268, W, H - 250), fill=(255, 255, 255, 0)); d.rectangle((0, 150, W, 162), fill=(255, 255, 255, 0))
    for side in (0, 1):
        x = W // 4 + side * W // 2
        for i, ch in enumerate('톡탄'): d.text((x, 640 + i * 720), ch, font=F('black.ttf', 800), fill=(255, 255, 255, 255), anchor='mm')
        d.text((x, 1790), ko, font=F('bold.ttf', 128), fill=(255, 255, 255, 255), anchor='mm')
        d.text((x, 1908), '탄산음료 355 mL', font=F('bold.ttf', 58), fill=(255, 255, 255, 255), anchor='mm')
        x2 = side * W // 2 + 40; d.text((x2 + 40, 520), f'원재료  정제수, {ko.split()[0]}과즙농축액 3%,\n이산화탄소, 구연산, 천연향료\n\n직사광선을 피해 서늘한 곳에 두고\n개봉 후에는 바로 드세요.\n\n얼리거나 가열하지 마세요.', font=F('bold.ttf', 34), fill=(255, 255, 255, 235), spacing=16)
        import random; r = random.Random(7); bx = x2 + 60
        d.rectangle((bx - 20, 1240, bx + 330, 1470), fill=(255, 255, 255, 255)); cx = bx
        while cx < bx + 300: w = r.choice((3, 3, 6, 9)); d.rectangle((cx, 1260, cx + w, 1450), fill=(15, 15, 15, 255)); cx += w + r.choice((3, 6, 9))
    im.save(f'assets/label-{key}.png')
label('lemon', '레몬 탄산수', '', (244, 186, 0), (205, 140, 0))
label('pome', '석류 탄산수', '', (176, 12, 38), (120, 4, 24))
label('lime', '라임 탄산수', '', (58, 128, 30), (28, 84, 18))
