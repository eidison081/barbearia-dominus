# Dom fluido: deforma a imagem inteira de forma suave (sem camadas, sem rastro)
# Mao/dedos acenam, cabeca inclina, orelha/pescoco/ombro acompanham, pes fixos.
from PIL import Image
import numpy as np, math

def bilinear_rgba_premultiplied(im, sx, sy):
    h, w, _ = im.shape
    valid = (sx >= 0) & (sx < w - 1) & (sy >= 0) & (sy < h - 1)
    sx = np.clip(sx, 0, w - 1.001); sy = np.clip(sy, 0, h - 1.001)
    x0 = sx.astype(np.int32); y0 = sy.astype(np.int32)
    fx = (sx - x0)[..., None]; fy = (sy - y0)[..., None]
    src = im.astype(np.float32) / 255.0
    alpha = src[..., 3:4]; src[..., :3] *= alpha
    a = src[y0, x0]; b = src[y0, x0 + 1]; c = src[y0 + 1, x0]; d = src[y0 + 1, x0 + 1]
    top = a * (1 - fx) + b * fx; bottom = c * (1 - fx) + d * fx
    result = top * (1 - fy) + bottom * fy
    result *= valid[..., None]
    out_alpha = result[..., 3:4]; rgb = np.zeros_like(result[..., :3])
    np.divide(result[..., :3], out_alpha, out=rgb, where=out_alpha > 1e-6)
    out = np.concatenate([rgb, out_alpha], axis=2)
    return np.clip(out * 255, 0, 255).astype(np.uint8)

im = np.array(Image.open('dom-acenar-livre.png').convert('RGBA'))
h, w, _ = im.shape
yy, xx = np.mgrid[0:h, 0:w].astype(float)
frames = []
for i in range(48):
    t = i / 48 * 2 * math.pi
    top  = np.clip((430 - yy) / 430, 0, 1) ** 1.6
    hand = np.exp(-(((xx - 105) / 150) ** 2 + ((yy - 150) / 190) ** 2))
    head = np.exp(-(((xx - 360) / 210) ** 2 + ((yy - 165) / 200) ** 2))
    dx = 7 * math.sin(t * 2) * hand + 4 * math.sin(t) * head + 1.5 * math.sin(t) * top
    dy = 3 * math.sin(t * 2 + 1) * hand + 2.5 * math.sin(t * 2) * head - 2 * math.sin(t) * top
    out = bilinear_rgba_premultiplied(im, xx - dx, yy - dy)
    frames.append(Image.fromarray(out, 'RGBA'))
frames[0].save('dom-fluido.webp', save_all=True, append_images=frames[1:], duration=60, loop=0, lossless=True)
