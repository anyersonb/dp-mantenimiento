"""Reduce fotos para leerlas: shrink.py IN OUT [lado]"""
import sys
from PIL import Image, ImageOps
im=ImageOps.exif_transpose(Image.open(sys.argv[1])).convert('RGB'); s=int(sys.argv[3]) if len(sys.argv)>3 else 1900
im.thumbnail((s,s)); im.save(sys.argv[2],quality=85); print(im.size)
