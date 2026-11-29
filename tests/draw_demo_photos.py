"""Draws the made-up canopy pictures in tests/fixtures/photos, which stand in
for grow photos in the demo data and the screenshots. Fan leaves, buds and
pistils on a soft green background, so no real plant (or cultivar) is in
them. Each is drawn from a fixed seed, so it comes out the same every time.

    python3 tests/draw_demo_photos.py tests/fixtures/photos

It needs Pillow. The pictures are already in the repository, so this is only
for adding more or changing them.
"""
import math, random, sys
from PIL import Image, ImageDraw, ImageFilter

OUT = sys.argv[1]
W, H, S = 1000, 750, 2  # drawn at 2x, then shrunk, for smooth edges

def leaflet(cx, cy, angle, length, width, teeth=14):
    pts_l, pts_r = [], []
    for i in range(0, 61):
        t = i / 60
        w = width * (math.sin(math.pi * t) ** 0.85) * (1 - 0.35 * t)
        # serrated edge
        if 0.08 < t < 0.92:
            w *= 1 + 0.12 * (1 if (t * teeth) % 1 < 0.5 else -0.4)
        x = t * length
        pts_l.append((x, w)); pts_r.append((x, -w))
    pts = pts_l + pts_r[::-1]
    ca, sa = math.cos(angle), math.sin(angle)
    return [(cx + x * ca - y * sa, cy + x * sa + y * ca) for x, y in pts]

def fan_leaf(d, cx, cy, size, rot, colour, vein):
    n = random.choice([5, 7, 7, 9])
    spread = math.radians(random.uniform(150, 200))
    for k in range(n):
        f = k / (n - 1) - 0.5
        a = rot + f * spread
        length = size * (1 - 0.75 * abs(f) ** 1.4)
        poly = leaflet(cx, cy, a, length, length * 0.11)
        d.polygon(poly, fill=colour)
        d.line([(cx, cy), (cx + length * 0.95 * math.cos(a), cy + length * 0.95 * math.sin(a))], fill=vein, width=max(2, int(size / 120)))
    d.line([(cx, cy), (cx - size * 0.5 * math.cos(rot), cy - size * 0.5 * math.sin(rot))], fill=vein, width=max(3, int(size / 70)))

def bud(d, cx, cy, r):
    for _ in range(int(r * 2.2)):
        a = random.uniform(0, 2 * math.pi); q = random.uniform(0, 1) ** 0.6 * r
        x, y = cx + q * math.cos(a), cy + q * math.sin(a) * 1.35
        s = random.uniform(r * 0.06, r * 0.16)
        g = random.choice([(150, 196, 110), (176, 210, 140), (124, 170, 92), (196, 222, 168)])
        d.ellipse([x - s, y - s, x + s, y + s], fill=g)
    for _ in range(int(r * 0.9)):  # pistils
        a = random.uniform(0, 2 * math.pi); q = random.uniform(0.2, 1) * r
        x, y = cx + q * math.cos(a), cy + q * math.sin(a) * 1.35
        b = random.uniform(-1, 1); L = r * random.uniform(0.12, 0.3)
        c = random.choice([(222, 140, 58), (236, 170, 90), (205, 120, 48), (240, 236, 220)])
        d.line([(x, y), (x + L * math.cos(a + b), y + L * math.sin(a + b))], fill=c, width=max(2, int(r / 55)))
    for _ in range(int(r * 4)):  # trichome sparkle
        a = random.uniform(0, 2 * math.pi); q = random.uniform(0, 1) * r
        x, y = cx + q * math.cos(a), cy + q * math.sin(a) * 1.35
        s = random.uniform(1.2, 2.6) * S
        d.ellipse([x - s, y - s, x + s, y + s], fill=(244, 248, 236))

def picture(seed, leaves, buds, hue):
    random.seed(seed)
    img = Image.new('RGB', (W * S, H * S))
    d = ImageDraw.Draw(img)
    top, bottom = [(14, 38, 20), (18, 46, 26), (20, 34, 18)][hue], [(46, 92, 44), (58, 104, 50), (70, 92, 40)][hue]
    for y in range(H * S):
        t = y / (H * S)
        d.line([(0, y), (W * S, y)], fill=tuple(int(top[i] + (bottom[i] - top[i]) * t) for i in range(3)))
    # far layer: soft, out of focus
    far = Image.new('RGBA', img.size, (0, 0, 0, 0)); fd = ImageDraw.Draw(far)
    for _ in range(leaves):
        fan_leaf(fd, random.uniform(0, W * S), random.uniform(0, H * S), random.uniform(260, 520) * S / 2, random.uniform(0, 2 * math.pi),
                 (52, 104, 48, 210), (40, 84, 38, 210))
    for _ in range(18):
        x, y, r = random.uniform(0, W * S), random.uniform(0, H * S), random.uniform(20, 70) * S
        fd.ellipse([x - r, y - r, x + r, y + r], fill=(170, 210, 140, 40))
    far = far.filter(ImageFilter.GaussianBlur(14 * S))
    img.paste(far, (0, 0), far)
    # near layer: sharp
    near = Image.new('RGBA', img.size, (0, 0, 0, 0)); nd = ImageDraw.Draw(near)
    for _ in range(max(2, leaves // 2)):
        g = random.choice([(66, 128, 56), (74, 140, 62), (58, 118, 52), (84, 148, 70)])
        fan_leaf(nd, random.uniform(0, W * S), random.uniform(H * S * 0.2, H * S), random.uniform(300, 560) * S / 2,
                 random.uniform(0, 2 * math.pi), g + (255,), (46, 96, 42, 255))
    for _ in range(buds):
        bud(nd, random.uniform(W * S * 0.15, W * S * 0.85), random.uniform(H * S * 0.2, H * S * 0.75), random.uniform(70, 130) * S)
    near = near.filter(ImageFilter.GaussianBlur(0.6 * S))
    img.paste(near, (0, 0), near)
    return img.resize((W, H), Image.LANCZOS)

specs = [(11, 14, 0, 0), (23, 12, 0, 1), (37, 10, 1, 1), (41, 9, 3, 1), (53, 7, 4, 2), (67, 8, 2, 0)]
for n, (seed, leaves, buds, hue) in enumerate(specs, start=1):
    img = picture(seed, leaves, buds, hue)
    img.save(f'{OUT}/demo-{n}.jpg', quality=78, optimize=True, progressive=True)
    img.resize((480, 360), Image.LANCZOS).save(f'{OUT}/demo-{n}-t.jpg', quality=78, optimize=True)
    print('demo', n)
