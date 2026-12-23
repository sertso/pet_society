import json, os, tempfile, unittest
from PIL import Image
from pack_atlas import MAX_SIDE, pack, shelves


def write_raw(raw, anims, name='meta.json'):
    meta = dict(cat='testcat', size=100, origin=[50, 80], anims={an: dict(
        fps=12, loop=True, frames=2, dirs={'S': dict(head_anchor=[dict(x=40, y=20, angle=0)] * 2)}) for an in anims})
    with open(os.path.join(raw, name), 'w') as fh:
        json.dump(meta, fh)
    for an in anims:
        for f in range(2):
            im = Image.new('RGBA', (100, 100), (0, 0, 0, 0))
            im.paste((255, 0, 0, 255), (40, 30, 60, 70))  # the "cat"
            im.save(os.path.join(raw, f'{an}_S_{f:02d}.png'))


class PackAtlasTest(unittest.TestCase):
    def test_trims_frames_and_scales_anchors(self):
        with tempfile.TemporaryDirectory() as raw, tempfile.TemporaryDirectory() as out:
            write_raw(raw, ['walk'])
            path, n = pack(raw, out, cell=200, width=300)
            self.assertEqual(n, 2)
            with open(os.path.join(out, 'testcat.json')) as fh:
                doc = json.load(fh)
            f = doc['frames']['walk_S_01']
            self.assertEqual(f['sourceSize'], dict(w=200, h=200))
            # Resampling may add a pixel or so of soft edge around the 40 x 80 shape.
            self.assertAlmostEqual(f['spriteSourceSize']['x'], 80, delta=5)
            self.assertAlmostEqual(f['spriteSourceSize']['y'], 60, delta=5)
            self.assertAlmostEqual(f['frame']['w'], 40, delta=10)
            self.assertAlmostEqual(f['frame']['h'], 80, delta=10)
            p = doc['meta']['porchlings']
            self.assertEqual(p['origin'], [100, 160])
            self.assertEqual(p['anims']['walk']['dirs']['S']['head_anchor'][0]['x'], 80)
            with Image.open(path) as sheet:  # the frame really is where the json says
                fr = f['frame']
                self.assertGreater(sheet.convert('RGBA').getpixel((fr['x'] + fr['w'] // 2, fr['y'] + fr['h'] // 2))[3], 250)

    def test_merges_split_renders(self):
        with tempfile.TemporaryDirectory() as raw, tempfile.TemporaryDirectory() as out:
            write_raw(raw, ['walk'], 'meta_walk.json')
            write_raw(raw, ['eat'], 'meta_eat.json')
            self.assertEqual(pack(raw, out, cell=100, width=300)[1], 4)

    def test_shelves_never_overlap(self):
        sizes = {str(i): (30 + i * 7 % 40, 20 + i * 11 % 50) for i in range(40)}
        pos, height = shelves(sizes, 200)
        rects = [(*pos[n], *sizes[n]) for n in sizes]
        for i, (x, y, w, h) in enumerate(rects):
            self.assertLessEqual(x + w, 200)
            self.assertLessEqual(y + h, height)
            for x2, y2, w2, h2 in rects[i + 1:]:
                self.assertFalse(x < x2 + w2 and x2 < x + w and y < y2 + h2 and y2 < y + h)

    def test_texture_limit(self):
        self.assertLessEqual(MAX_SIDE, 4096)


if __name__ == '__main__':
    unittest.main()
