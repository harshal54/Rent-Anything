import { Ionicons } from '@expo/vector-icons';

type IconName = keyof typeof Ionicons.glyphMap;

const SLUG_ICON_MAP: Record<string, IconName> = {
  'blazers-suits': 'shirt-outline',
  'cameras-photography': 'camera-outline',
  'laptops-computers': 'laptop-outline',
  furniture: 'bed-outline',
  'cars-bikes': 'car-sport-outline',
  'dresses-accessories': 'bag-handle-outline',
  'event-equipment': 'musical-notes-outline',
  'sports-equipment': 'basketball-outline',
  electronics: 'game-controller-outline',
};

/**
 * Resolve the matching Ionicons icon for a rental category based on slug or name.
 */
export function getCategoryIcon(slug?: string | null, name?: string | null): IconName {
  const normalizedSlug = (slug || '').trim().toLowerCase();
  if (normalizedSlug && SLUG_ICON_MAP[normalizedSlug]) {
    return SLUG_ICON_MAP[normalizedSlug];
  }

  const hay = `${normalizedSlug} ${(name || '').toLowerCase()}`;
  if (/camera|dslr|photo|lens|video/.test(hay)) return 'camera-outline';
  if (/laptop|computer|macbook|pc|monitor/.test(hay)) return 'laptop-outline';
  if (/blazer|suit|shirt|apparel|menswear/.test(hay)) return 'shirt-outline';
  if (/dress|gown|accessori|jewel|handbag|bag|fashion/.test(hay)) return 'bag-handle-outline';
  if (/furniture|sofa|chair|desk|bed|living|table/.test(hay)) return 'bed-outline';
  if (/car|bike|vehicle|auto|motor|scooter|sedan|suv/.test(hay)) return 'car-sport-outline';
  if (/event|sound|music|audio|stage|light|speaker|projector/.test(hay)) return 'musical-notes-outline';
  if (/sport|gym|fitness|camp|cycl|trek/.test(hay)) return 'basketball-outline';
  if (/electronic|drone|console|gaming|gadget/.test(hay)) return 'game-controller-outline';
  if (/tool|drill|hardware|construct/.test(hay)) return 'construct-outline';
  if (/watch|luxury/.test(hay)) return 'watch-outline';

  return 'pricetag-outline';
}
