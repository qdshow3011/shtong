#!/usr/bin/env python3
"""Generate the iOS AppIcon set from client/assets/images/icon.png.

Usage: python3 client/tool/generate_ios_icons.py [source.png]
Requires Pillow. Output: client/ios/Runner/Assets.xcassets/AppIcon.appiconset/
The source has transparent rounded corners; iOS icons must be opaque, so
transparent pixels are filled by extending each row's nearest opaque color
(the background gradient) instead of compositing on a flat color.
"""
import json
import sys
from pathlib import Path

from PIL import Image

# (idiom, size_pt, scale) — iPhone + iPad (TARGETED_DEVICE_FAMILY 1,2) + marketing.
ICONS = [
    ("iphone", 20, 2), ("iphone", 20, 3),
    ("iphone", 29, 2), ("iphone", 29, 3),
    ("iphone", 40, 2), ("iphone", 40, 3),
    ("iphone", 60, 2), ("iphone", 60, 3),
    ("ipad", 20, 1), ("ipad", 20, 2),
    ("ipad", 29, 1), ("ipad", 29, 2),
    ("ipad", 40, 1), ("ipad", 40, 2),
    ("ipad", 76, 1), ("ipad", 76, 2),
    ("ipad", 83.5, 2),
    ("ios-marketing", 1024, 1),
]


def flatten(img):
    img = img.convert("RGBA")
    px = img.load()
    w, h = img.size
    out = Image.new("RGB", (w, h))
    opx = out.load()
    for y in range(h):
        opaque = [x for x in range(w) if px[x, y][3] == 255]
        if not opaque:
            raise SystemExit(f"source row {y} is fully transparent; cannot flatten")
        first, last = opaque[0], opaque[-1]
        for x in range(w):
            r, g, b, a = px[x, y]
            if a == 255:
                opx[x, y] = (r, g, b)
            elif x < first:
                opx[x, y] = px[first, y][:3]
            elif x > last:
                opx[x, y] = px[last, y][:3]
            else:
                bg = px[first, y][:3]
                opx[x, y] = tuple(round(c * a / 255 + bg[i] * (1 - a / 255))
                                   for i, c in enumerate((r, g, b)))
    return out


def size_label(pt):
    return str(int(pt)) if pt == int(pt) else str(pt)


def main():
    client = Path(__file__).resolve().parent.parent
    src = Path(sys.argv[1]) if len(sys.argv) > 1 else client / "assets/images/icon.png"
    dest = client / "ios/Runner/Assets.xcassets/AppIcon.appiconset"
    dest.mkdir(parents=True, exist_ok=True)
    base = flatten(Image.open(src))
    if base.size != (1024, 1024):
        base = base.resize((1024, 1024), Image.LANCZOS)
    images = []
    for idiom, pt, scale in ICONS:
        px = round(pt * scale)
        name = f"Icon-App-{size_label(pt)}x{size_label(pt)}@{scale}x.png"
        base.resize((px, px), Image.LANCZOS).save(dest / name)
        images.append({
            "filename": name,
            "idiom": idiom,
            "scale": f"{scale}x",
            "size": f"{size_label(pt)}x{size_label(pt)}",
        })
        print(f"{name}: {px}x{px}")
    contents = {"images": images, "info": {"author": "xcode", "version": 1}}
    (dest / "Contents.json").write_text(json.dumps(contents, indent=2) + "\n")
    print(f"wrote {len(images)} icons + Contents.json to {dest}")


if __name__ == "__main__":
    main()
