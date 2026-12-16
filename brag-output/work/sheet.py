import sys
from PIL import Image
name=sys.argv[1]; fr=[int(x) for x in sys.argv[2:]]; w,h=470,836
ims=[Image.open(f'stills/{f:04d}.jpg') for f in fr]
s=Image.new('RGB',(len(ims)*(w+8),h),(255,255,255))
for i,im in enumerate(ims): s.paste(im.resize((w,h),Image.LANCZOS),(i*(w+8),0))
s.save(f'stills/{name}.jpg',quality=88); print(s.size)
