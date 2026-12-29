import sys; from PIL import Image
h=int(sys.argv[2]); I=[Image.open(p).convert('RGB') for p in sys.argv[3:]]; I=[i.resize((i.width*h//i.height,h)) for i in I]; o=Image.new('RGB',(sum(i.width+6 for i in I),h)); x=0
for i in I: o.paste(i,(x,0)); x+=i.width+6
o.save(sys.argv[1])
