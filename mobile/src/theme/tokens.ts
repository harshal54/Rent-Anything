import { Platform, StyleSheet } from 'react-native';

/**
 * Luxury Midnight Navy & Velvet Crimson/Blush Rose palette
 * inspired by deep slate-navy blues (#131C2E -> #567397) and
 * velvet burgundy-to-blush roses (#4F1020 -> #E8A5B8).
 */
export const colors = {
  bg: '#F7F5F8', // silk alabaster pearl
  bgElevated: '#FFFFFF',
  surfaceMuted: '#F2EFF4', // soft cashmere grey
  lavenderTint: '#FBF0F3', // soft blush rose tint
  lavenderBorder: '#EFCBD6', // delicate rose hairline border
  cardSolid: '#FFFFFF',
  border: '#E5E0EA',

  // Navy & Burgundy luxury brand scale
  violetDeep: '#131C2E', // midnight obsidian navy
  violetDark: '#781830', // royal burgundy wine
  violetPrimary: '#A32244', // velvet crimson (primary accent)
  violetBright: '#C43C5D', // satin rose crimson
  violetLight: '#D86384', // dusty blush rose
  violetSoftText: '#B8CBE0', // mist steel-blue text on dark navy headers

  // Supporting slate-navy & steel-blue tones
  navyDeep: '#131C2E',
  navyMid: '#243550',
  navySteel: '#455E7C',
  navySoftTint: '#EEF2F7',
  navyBorder: '#D5DFEB',

  // Aliases
  cyan: '#3D5578',
  indigo: '#1D2B44',
  darkInk: '#FFFFFF',

  // Luminous blush rose accent (replaces harsh yellow)
  accentYellow: '#E8A5B8',
  yellowSoft: '#FBEFF3',

  // Semantic accents mapped cleanly to the luxury palette
  coral: '#C43C5D',
  rose: '#C81E4A', // sharp crimson-red for form validation & destructive icons
  emerald: '#2A3E5D',
  amber: '#911E37',

  text: '#131C2E', // midnight navy ink
  textSecondary: '#334460', // deep slate navy
  textMuted: '#687890', // muted steel slate
  textDim: '#97A3B6',
  white: '#FFFFFF',
};

export const gradients = {
  heroSplash: ['#0F1726', '#1D2B44', '#5A1427'] as const,
  headerPurple: ['#131C2E', '#243550'] as const,
  ctaViolet: ['#C43C5D', '#781830'] as const,
  promoBanner: ['#1D2B44', '#781830'] as const,
};

export const spacing = {
  xs: 6,
  sm: 10,
  md: 16,
  lg: 22,
  xl: 28,
};

export const radius = {
  sm: 8,
  md: 12,
  lg: 16,
  pill: 999,
};

export const cardShadow = Platform.select({
  ios: {
    shadowColor: '#131C2E',
    shadowOffset: { width: 0, height: 3 },
    shadowOpacity: 0.08,
    shadowRadius: 8,
  },
  android: {
    elevation: 3,
  },
  default: {},
});

export const sharedStyles = StyleSheet.create({
  screen: {
    flex: 1,
    backgroundColor: colors.bg,
  },
  glassCard: {
    backgroundColor: colors.cardSolid,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    ...cardShadow,
  },
  rowBetween: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  rowCenter: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  title: {
    color: colors.text,
    fontSize: 22,
    fontWeight: '800',
  },
  subtitle: {
    color: colors.textMuted,
    fontSize: 13,
  },
});
