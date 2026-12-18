"""Cat looks: only body type, colors and patterns. Adding a cat = adding an entry here."""
from . import lib

LOOKS = {
    'ginger_tabby': dict(body='standard', fur=lambda: lib.banded('fur', '#f0a05a', '#d97a3a'), belly='#fbf3e8'),
    'tuxedo':       dict(body='chubby', fur=lambda: lib.mat('fur', '#34343f', 0.6, sss=0.08), belly='#f7f4ef',
                         muzzle='#f7f4ef', eye='#e8c040'),
    'siamese':      dict(body='fluffy', fur=lambda: lib.mat('fur', '#f3e6d0', 0.65, sss=0.12), points='#7a5646',
                         belly='#fbf3e8', muzzle='#8a6450', eye='#7fb6e8', nose='#7a5a4c'),
    'calico':       dict(body='standard', fur=lambda: lib.spotted('fur', '#fbf3e8', '#e8934a', 2.6, 0.5), belly='#fbf3e8'),
}
