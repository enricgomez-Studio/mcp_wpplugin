"""Plantilla de portada de proyectos web de enricgomez.com (2400x1800), medida sobre las portadas
de Hotel Miami (1545), Núria Grima (1793) y Nila Cakes (1895).
Uso: python3 portada.py escritorio.png movil.png salida.jpg [R,G,B del tono de arriba a la derecha]
- escritorio.png: captura 1440x900 (@2x vale), se pega a 1918x1199.
- movil.png: captura de 390 px de ancho (@3x vale); se usa la parte de arriba.
"""
import sys
from PIL import Image, ImageDraw, ImageFilter
W, H = 2400, 1800
BX, BY, BW, BAR = 144, 199, 1918, 57          # navegador
PX, PY, PW, PH, BEZ = 1782, 876, 498, 815, 20  # móvil
TL, BL, BR = (238, 241, 246), (202, 230, 241), (230, 233, 238)

def mask(size, r):
    m = Image.new('L', size, 0); ImageDraw.Draw(m).rounded_rectangle([0, 0, size[0]-1, size[1]-1], r, fill=255); return m

def shadow(c, box, r, blur=45, off=28, alpha=80):
    s = Image.new('RGBA', c.size, (0, 0, 0, 0))
    ImageDraw.Draw(s).rounded_rectangle([box[0], box[1]+off, box[2], box[3]+off], r, fill=(24, 36, 43, alpha))
    c.alpha_composite(s.filter(ImageFilter.GaussianBlur(blur)))

def fondo(tr):
    b = Image.new('RGB', (W, H)); d = ImageDraw.Draw(b)
    d.rectangle([0, 0, W//2, H//2], fill=TL); d.rectangle([W//2, 0, W, H//2], fill=tr)
    d.rectangle([0, H//2, W//2, H], fill=BL); d.rectangle([W//2, H//2, W, H], fill=BR)
    return b.filter(ImageFilter.GaussianBlur(260)).convert('RGBA')

def portada(desk, mob, out, tr=(220, 201, 194)):
    c = fondo(tr)
    # navegador
    ch = round(BW * 900 / 1440)
    br = Image.new('RGBA', (BW, BAR + ch), (242, 242, 242, 255)); d = ImageDraw.Draw(br)
    for x, col in ((38, (255, 95, 87)), (77, (254, 188, 46)), (116, (40, 200, 64))):
        d.ellipse([x-10.5, 28-10.5, x+10.5, 28+10.5], fill=col)
    d.rounded_rectangle([576, 15, 1342, 40], 12, fill=(255, 255, 255))
    s = Image.open(desk).convert('RGB'); s = s.crop((0, 0, s.width, round(s.width * 900 / 1440))).resize((BW, ch), Image.LANCZOS)
    br.paste(s, (0, BAR)); br.putalpha(mask(br.size, 16))
    shadow(c, (BX, BY, BX+BW, BY+br.height), 16)
    c.alpha_composite(br, (BX, BY))
    # móvil
    ph = Image.new('RGBA', (PW, PH), (16, 25, 32, 255))
    sw, sh = PW - 2*BEZ, PH - 2*BEZ
    m = Image.open(mob).convert('RGB'); m = m.resize((sw, round(sw * m.height / m.width)), Image.LANCZOS).crop((0, 0, sw, sh))
    ph.paste(m, (BEZ, BEZ), mask((sw, sh), 44)); ph.putalpha(mask((PW, PH), 64))
    shadow(c, (PX, PY, PX+PW, PY+PH), 64, alpha=95)
    c.alpha_composite(ph, (PX, PY))
    c.convert('RGB').save(out, quality=82, optimize=True, progressive=True)

if __name__ == '__main__':
    tr = tuple(int(v) for v in sys.argv[4].split(',')) if len(sys.argv) > 4 else (220, 201, 194)
    portada(sys.argv[1], sys.argv[2], sys.argv[3], tr)
