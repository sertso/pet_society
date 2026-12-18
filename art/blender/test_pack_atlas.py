import json, os, tempfile, unittest
from PIL import Image
from pack_atlas import pack


class PackAtlasTest(unittest.TestCase):
    def test_packs_frames_and_scales_anchors(self):
        with tempfile.TemporaryDirectory() as raw, tempfile.TemporaryDirectory() as out:
            meta = dict(cat='testcat', size=100, origin=[50, 80], anims={'walk': dict(
                fps=12, loop=True, frames=2, dirs={'S': dict(head_anchor=[dict(x=40, y=20, angle=0)] * 2)})})
            json.dump(meta, open(os.path.join(raw, 'meta.json'), 'w'))
            for f in range(2):
                Image.new('RGBA', (100, 100), (255, 0, 0, 255)).save(os.path.join(raw, f'walk_S_{f:02d}.png'))
            path, n = pack(raw, out, cell=50, cols=4)
            self.assertEqual(n, 2)
            doc = json.load(open(os.path.join(out, 'testcat.json')))
            self.assertEqual(doc['frames']['walk_S_01']['frame']['x'], 50)
            self.assertEqual(doc['meta']['porchlings']['origin'], [25.0, 40.0])
            self.assertEqual(doc['meta']['porchlings']['anims']['walk']['dirs']['S']['head_anchor'][0]['x'], 20.0)
            self.assertTrue(os.path.exists(path))


if __name__ == '__main__':
    unittest.main()
