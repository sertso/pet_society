import Phaser from 'phaser';
import { CANVAS_SIZE } from './resolution';
import { YardScene } from './scenes/YardScene';

new Phaser.Game({
  type: Phaser.AUTO,
  parent: 'game',
  backgroundColor: '#f6e9d6',
  scale: { mode: Phaser.Scale.FIT, autoCenter: Phaser.Scale.CENTER_BOTH, ...CANVAS_SIZE },
  scene: [YardScene],
});
