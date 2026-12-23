"""Cat looks: only body type, colors and patterns. Adding a cat = adding an entry here.
rarity and name are for the game catalog; the renderer ignores them.
A look with a `coat` (colours for soft.py) uses the soft one-piece model. The v1 colours (fur, belly, ...) are kept for the logo."""
from . import lib


def _solid(c, rough=0.6):
    return lambda: lib.mat('fur', c, rough, sss=0.1)


LOOKS = {
    # --- Common
    'ginger_tabby': dict(rarity='common', name='Ginger', body='standard',
                         fur=lambda: lib.banded('fur', '#f0a05a', '#d97a3a'), belly='#fbf3e8',  # v1 model: still used by the logo
                         coat=dict(base='#f79c48', stripe='#d9641c', white='#fff7ec', ear='#f59a9c', blush='#f58c7c')),
    'smokey':       dict(rarity='common', name='Smokey', body='chubby', fur=_solid('#9a9aa6'), belly='#e9e7ee', eye='#e8c040',
                         coat=dict(pattern='solid', base='#8f93a3', white='#eceaf0', eye='#f0c63c')),
    'midnight':     dict(rarity='common', name='Midnight', body='standard', fur=_solid('#26262e', 0.5), eye='#c8d84a',
                         muzzle='#3a3a44', nose='#4a3a44',
                         coat=dict(pattern='solid', base='#2a2a36', muzzle='#474756', sock='#2a2a36', tip='#2a2a36', ear='#a8788a', blush='#6a4a5c', nose='#c98a98', eye='#cfe04a', line='#17171e', lid='#a9a9bd', whisker='#d9d9e4')),
    'tuxedo':       dict(rarity='common', name='Tux', body='chubby', fur=_solid('#34343f'), belly='#f7f4ef',
                         muzzle='#f7f4ef', eye='#e8c040',
                         coat=dict(pattern='bicolor', base='#2e2f3b', white='#fbf8f3', ear='#e39aa2', blush='#f0a59c', eye='#f0c63c', lid='#b4b4c4')),
    'cream_tabby':  dict(rarity='common', name='Biscuit', body='standard',
                         fur=lambda: lib.banded('fur', '#ead2ad', '#cfae80'), belly='#fbf3e8', eye='#8a6a3a',
                         coat=dict(base='#f0d7ae', stripe='#d3a86c', white='#fff9ee', eye='#a9773a')),
    # --- Uncommon
    'calico':       dict(rarity='uncommon', name='Patches', body='standard',
                         fur=lambda: lib.spotted('fur', '#fbf3e8', '#e8934a', 2.6, 0.5), belly='#fbf3e8', eye='#6fa356',
                         coat=dict(pattern='patches', base='#fff8ee', stripe='#ee9142', dark='#4d3d3c', tip='#4d3d3c', white='#fff8ee', eye='#74b558', whisker='#ece6df')),
    'silver_tabby': dict(rarity='uncommon', name='Silver', body='standard',
                         fur=lambda: lib.banded('fur', '#c9cbd2', '#6e7280', 0.6, width=0.4), belly='#f4f4f6', eye='#6fbf6a',
                         coat=dict(base='#c6cad4', stripe='#656b7c', white='#f8f8fb', eye='#6cc46a')),
    'leopard':      dict(rarity='uncommon', name='Pepper', body='standard',
                         fur=lambda: lib.spotted('fur', '#e6b56e', '#6b4a2e', 6.0, 0.58), belly='#fbf3e8', eye='#6fbf6a',
                         coat=dict(pattern='spots', base='#ecb768', stripe='#5b3a24', mid='#c98440', white='#fff3df', eye='#6cc46a')),
    'blue_british': dict(rarity='uncommon', name='Earl', body='chubby', fur=_solid('#8a96a8'), eye='#e89a3a',
                         muzzle='#a3adbd', nose='#6e7890',
                         coat=dict(pattern='solid', base='#7f90ab', muzzle='#a2b0c6', sock='#7f90ab', tip='#7f90ab', eye='#f39a34', nose='#66728c', line='#3c4559')),
    # --- Rare
    'siamese':      dict(rarity='rare', name='Mochi', body='fluffy', fur=_solid('#f3e6d0', 0.65), points='#7a5646',
                         belly='#fbf3e8', muzzle='#8a6450', eye='#7fb6e8', nose='#7a5a4c',
                         coat=dict(pattern='points', base='#f7ead5', stripe='#8a624f', white='#fff6e8', muzzle='#94705d', sock='#7a5444', tip='#6b4638', ear='#d99a8f', blush='#e0a08c', eye='#69b4f2', nose='#5a3a30', line='#3a241c', lid='#3a241c')),
    'snowball':     dict(rarity='rare', name='Snowball', body='fluffy', fur=_solid('#fbfaf7', 0.7), eye='#7fb6e8',
                         coat=dict(pattern='solid', base='#fffaf1', ear='#f7b3ba', blush='#f9b9b4', eye='#69b4f2', line='#8a6a6a', lid='#7a5f66', whisker='#d5dae4')),
    'maine_coon':   dict(rarity='rare', name='Bear', body='fluffy',
                         fur=lambda: lib.banded('fur', '#a8743e', '#5e3e24', 0.7, width=0.42), belly='#efe2cc', eye='#d9a83a',
                         coat=dict(base='#b57c40', stripe='#573619', white='#f6e7cd', eye='#e8b53a', ear_tuft=True)),
    # --- Epic
    'lavender':     dict(rarity='epic', name='Lavender', body='fluffy', fur=_solid('#b9a6dc', 0.65), belly='#efe8fa',
                         eye='#e87fb0', nose='#e87fb0', eye_glow=0.3,
                         coat=dict(pattern='solid', base='#b9a2e6', white='#f3ebff', sock='#9a80d4', tip='#8a6ccb', ear='#f49cc8', blush='#f08cc0', eye='#f07ab4', nose='#ee7fb2', line='#5b3f7d')),
    'mint':         dict(rarity='epic', name='Minty', body='standard',
                         fur=lambda: lib.banded('fur', '#a6e0c8', '#62b494'), belly='#effaf5', eye='#3a8a9a', eye_glow=0.3,
                         coat=dict(base='#a3e6cb', stripe='#4fb48f', white='#f3fff9', ear='#f7a6b0', eye='#2f93ad', line='#2f6353')),
    # --- Legendary
    'moon_cat':     dict(rarity='legendary', name='Luna', body='fluffy',
                         fur=lambda: lib.spotted('fur', '#2f3a66', '#f1d36a', 9.0, 0.7), belly='#4a5688',
                         muzzle='#4a5688', eye='#ffd95a', eye_glow=2.5, nose='#f1c04a',
                         coat=dict(pattern='stars', base='#2c3466', stripe='#ffd662', white='#5462a6', muzzle='#5f6db0', sock='#4a589c', tip='#ffd662', ear='#9a86d6', blush='#7a5cae', eye='#ffdc5e', nose='#f6c44e', line='#161d42', lid='#ffd662', whisker='#e9ecff')),
}
