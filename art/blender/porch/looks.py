"""Cat looks: only body type, colors and patterns. Adding a cat = adding an entry here.
rarity and name are for the game catalog; the renderer ignores them.
A look with a `coat` (colours for soft.py) uses the soft one-piece model; the others still use the v1 model."""
from . import lib


def _solid(c, rough=0.6):
    return lambda: lib.mat('fur', c, rough, sss=0.1)


LOOKS = {
    # --- Common
    'ginger_tabby': dict(rarity='common', name='Ginger', body='standard',
                         fur=lambda: lib.banded('fur', '#f0a05a', '#d97a3a'), belly='#fbf3e8',  # v1 model: still used by the logo
                         coat=dict(base='#f79c48', stripe='#d9641c', white='#fff7ec', ear='#f59a9c', blush='#f58c7c')),
    'smokey':       dict(rarity='common', name='Smokey', body='chubby', fur=_solid('#9a9aa6'), belly='#e9e7ee', eye='#e8c040'),
    'midnight':     dict(rarity='common', name='Midnight', body='standard', fur=_solid('#26262e', 0.5), eye='#c8d84a',
                         muzzle='#3a3a44', nose='#4a3a44'),
    'tuxedo':       dict(rarity='common', name='Tux', body='chubby', fur=_solid('#34343f'), belly='#f7f4ef',
                         muzzle='#f7f4ef', eye='#e8c040'),
    'cream_tabby':  dict(rarity='common', name='Biscuit', body='standard',
                         fur=lambda: lib.banded('fur', '#ead2ad', '#cfae80'), belly='#fbf3e8', eye='#8a6a3a'),
    # --- Uncommon
    'calico':       dict(rarity='uncommon', name='Patches', body='standard',
                         fur=lambda: lib.spotted('fur', '#fbf3e8', '#e8934a', 2.6, 0.5), belly='#fbf3e8', eye='#6fa356'),
    'silver_tabby': dict(rarity='uncommon', name='Silver', body='standard',
                         fur=lambda: lib.banded('fur', '#c9cbd2', '#6e7280', 0.6, width=0.4), belly='#f4f4f6', eye='#6fbf6a'),
    'leopard':      dict(rarity='uncommon', name='Pepper', body='standard',
                         fur=lambda: lib.spotted('fur', '#e6b56e', '#6b4a2e', 6.0, 0.58), belly='#fbf3e8', eye='#6fbf6a'),
    'blue_british': dict(rarity='uncommon', name='Earl', body='chubby', fur=_solid('#8a96a8'), eye='#e89a3a',
                         muzzle='#a3adbd', nose='#6e7890'),
    # --- Rare
    'siamese':      dict(rarity='rare', name='Mochi', body='fluffy', fur=_solid('#f3e6d0', 0.65), points='#7a5646',
                         belly='#fbf3e8', muzzle='#8a6450', eye='#7fb6e8', nose='#7a5a4c'),
    'snowball':     dict(rarity='rare', name='Snowball', body='fluffy', fur=_solid('#fbfaf7', 0.7), eye='#7fb6e8'),
    'maine_coon':   dict(rarity='rare', name='Bear', body='fluffy',
                         fur=lambda: lib.banded('fur', '#a8743e', '#5e3e24', 0.7, width=0.42), belly='#efe2cc', eye='#d9a83a'),
    # --- Epic
    'lavender':     dict(rarity='epic', name='Lavender', body='fluffy', fur=_solid('#b9a6dc', 0.65), belly='#efe8fa',
                         eye='#e87fb0', nose='#e87fb0', eye_glow=0.3),
    'mint':         dict(rarity='epic', name='Minty', body='standard',
                         fur=lambda: lib.banded('fur', '#a6e0c8', '#62b494'), belly='#effaf5', eye='#3a8a9a', eye_glow=0.3),
    # --- Legendary
    'moon_cat':     dict(rarity='legendary', name='Luna', body='fluffy',
                         fur=lambda: lib.spotted('fur', '#2f3a66', '#f1d36a', 9.0, 0.7), belly='#4a5688',
                         muzzle='#4a5688', eye='#ffd95a', eye_glow=2.5, nose='#f1c04a'),
}
