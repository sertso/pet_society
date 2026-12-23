"""Reference for the game client: put an accessory sprite on a cat frame using the
per-frame head anchor. Same math the Phaser code will use. Pillow only."""
from PIL import Image


def place(cat_img, acc_img, acc_anchor, frame_anchor):
    """acc_anchor: rest-pose anchor of the accessory render; frame_anchor: cat frame's anchor.
    Both dicts with x, y (pixels) and angle (degrees, + = leaning right). Both pictures must have the same cell size:
    scale the accessory and its anchor by cat cell / accessory cell first (moon_cat has 344 px cells)."""
    delta = frame_anchor['angle'] - acc_anchor['angle']
    moved = acc_img.rotate(-delta, resample=Image.BICUBIC, center=(acc_anchor['x'], acc_anchor['y']),
                           translate=(frame_anchor['x'] - acc_anchor['x'], frame_anchor['y'] - acc_anchor['y']))
    out = cat_img.copy()
    out.alpha_composite(moved)
    return out
