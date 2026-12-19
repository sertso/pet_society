import Phaser from 'phaser';
import { GAME_SIZE, YardScene } from './scenes/YardScene';

new Phaser.Game({
  type: Phaser.AUTO,
  parent: 'game',
  backgroundColor: '#f6e9d6',
  scale: { mode: Phaser.Scale.FIT, autoCenter: Phaser.Scale.CENTER_BOTH, ...GAME_SIZE },
  scene: [YardScene],
});
