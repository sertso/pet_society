// Rarity colours used for arrival badges and the shop (common grey -> legendary gold).
export const RARITY_COLORS: Record<string, string> = {
  common: '#8d8f94',
  uncommon: '#4f9d5a',
  rare: '#3f86d6',
  epic: '#9a5ccf',
  legendary: '#e0a81e',
};

export function rarityColor(rarity: string): string {
  return RARITY_COLORS[rarity] ?? RARITY_COLORS.common;
}

export function rarityLabel(rarity: string): string {
  return rarity.charAt(0).toUpperCase() + rarity.slice(1);
}
