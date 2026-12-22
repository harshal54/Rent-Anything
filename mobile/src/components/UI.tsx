import React from 'react';
import {
  ActivityIndicator,
  StyleProp,
  StyleSheet,
  Text,
  TextInput,
  TextInputProps,
  TouchableOpacity,
  View,
  ViewStyle,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { cardShadow, colors, gradients, radius, spacing } from '../theme/tokens';

export const AuroraScreen: React.FC<{
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
  edges?: Array<'top' | 'bottom' | 'left' | 'right'>;
}> = ({ children, style, edges = ['top', 'left', 'right'] }) => (
  <SafeAreaView style={[styles.screen, style]} edges={edges}>
    {children}
  </SafeAreaView>
);

export const GlassCard: React.FC<{
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
}> = ({ children, style }) => <View style={[styles.card, style]}>{children}</View>;

export const AuroraButton: React.FC<{
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  variant?: 'primary' | 'secondary' | 'danger' | 'outline';
  icon?: keyof typeof Ionicons.glyphMap;
  style?: StyleProp<ViewStyle>;
}> = ({ title, onPress, loading, disabled, variant = 'primary', icon, style }) => {
  const isDisabled = Boolean(disabled || loading);
  // primary = blue, secondary = yellow, outline = white/blue text, danger = white/dark text.
  const isGradient = variant === 'primary';
  const grad = gradients.ctaViolet;
  const bgStyle =
    variant === 'secondary'
      ? styles.btnSecondary
      : variant === 'danger'
        ? styles.btnDanger
        : variant === 'outline'
          ? styles.btnOutline
          : undefined;
  const textColor =
    variant === 'primary' ? colors.white : variant === 'outline' ? colors.violetPrimary : colors.text;

  return (
    <TouchableOpacity
      activeOpacity={0.85}
      disabled={isDisabled}
      onPress={onPress}
      style={[
        styles.btnBase,
        bgStyle,
        (isGradient || variant === 'secondary') && cardShadow,
        { overflow: 'hidden' },
        isDisabled && { opacity: 0.55 },
        style,
      ]}
    >
      {isGradient && (
        <LinearGradient
          colors={grad}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 0 }}
          style={StyleSheet.absoluteFill}
        />
      )}
      {loading ? (
        <ActivityIndicator size="small" color={textColor} />
      ) : (
        <View style={styles.btnInner}>
          {icon && <Ionicons name={icon} size={16} color={textColor} style={{ marginRight: 6 }} />}
          <Text style={[styles.btnText, { color: textColor }]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.85}>
            {title}
          </Text>
        </View>
      )}
    </TouchableOpacity>
  );
};

export const GlassInput: React.FC<
  TextInputProps & {
    label?: string;
    required?: boolean;
    icon?: keyof typeof Ionicons.glyphMap;
    error?: string;
  }
> = ({ label, required, icon, error, style, ...rest }) => (
  <View style={{ marginBottom: 14 }}>
    {label && (
      <Text style={styles.inputLabel}>
        {label}
        {required ? <Text style={{ color: colors.rose }}> *</Text> : null}
      </Text>
    )}
    <View style={[styles.inputWrap, error ? { borderColor: colors.rose, backgroundColor: '#FFF5F6' } : null]}>
      {icon && (
        <Ionicons
          name={icon}
          size={18}
          color={error ? colors.rose : colors.violetPrimary}
          style={{ marginRight: 10 }}
        />
      )}
      <TextInput
        placeholderTextColor={colors.textDim}
        selectionColor={colors.violetPrimary}
        style={[styles.inputField, style]}
        {...rest}
      />
    </View>
    {error ? (
      <View style={styles.errorRow}>
        <Ionicons name="alert-circle" size={13} color={colors.rose} />
        <Text style={styles.inputError}>{error}</Text>
      </View>
    ) : null}
  </View>
);

export const StatusBadge: React.FC<{ status: string }> = ({ status }) => {
  const normalized = status.toLowerCase();
  let bg = colors.navySoftTint;
  let fg = colors.navyMid;

  if (['active', 'approved', 'completed', 'confirmed', 'paid', 'processed', 'good'].includes(normalized)) {
    bg = colors.navySoftTint;
    fg = colors.navyMid;
  } else if (
    ['pending', 'pending_payment', 'pending_approval', 'pending_owner_approval', 'ready_for_pickup', 'return_pending'].includes(
      normalized
    )
  ) {
    bg = colors.lavenderTint;
    fg = colors.violetDark;
  } else if (['rejected', 'cancelled', 'overdue', 'disputed', 'damaged', 'missing', 'blocked'].includes(normalized)) {
    bg = '#F3EFF4';
    fg = colors.textSecondary;
  } else if (['rented_out', 'payment_completed'].includes(normalized)) {
    bg = colors.violetPrimary;
    fg = colors.white;
  }

  return (
    <View style={[styles.badge, { backgroundColor: bg }]}>
      <Text style={[styles.badgeText, { color: fg }]}>{status.replace(/_/g, ' ').toUpperCase()}</Text>
    </View>
  );
};

export const EmptyState: React.FC<{
  icon: keyof typeof Ionicons.glyphMap;
  title: string;
  subtitle: string;
}> = ({ icon, title, subtitle }) => (
  <GlassCard style={styles.emptyCard}>
    <View style={styles.emptyIconCircle}>
      <Ionicons name={icon} size={30} color={colors.violetPrimary} />
    </View>
    <Text style={styles.emptyTitle}>{title}</Text>
    <Text style={styles.emptySubtitle}>{subtitle}</Text>
  </GlassCard>
);

export const MenuRow: React.FC<{
  icon: keyof typeof Ionicons.glyphMap;
  title: string;
  subtitle?: string;
  onPress?: () => void;
  danger?: boolean;
  rightElement?: React.ReactNode;
}> = ({ icon, title, subtitle, onPress, danger, rightElement }) => (
  <TouchableOpacity
    activeOpacity={onPress ? 0.75 : 1}
    onPress={onPress}
    style={styles.menuRow}
    disabled={!onPress}
  >
    <View style={[styles.menuIconWell, danger && { backgroundColor: '#FDECEF' }]}>
      <Ionicons
        name={icon}
        size={18}
        color={danger ? colors.rose : colors.violetPrimary}
      />
    </View>
    <View style={{ flex: 1 }}>
      <Text style={[styles.menuTitle, danger && { color: colors.rose }]}>{title}</Text>
      {subtitle ? <Text style={styles.menuSubtitle}>{subtitle}</Text> : null}
    </View>
    {rightElement ?? <Ionicons name="chevron-forward" size={18} color={colors.textDim} />}
  </TouchableOpacity>
);

const styles = StyleSheet.create({
  screen: {
    flex: 1,
    backgroundColor: colors.bg,
  },
  card: {
    backgroundColor: colors.cardSolid,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    ...cardShadow,
  },
  // Rectangular, marketplace-style buttons.
  btnBase: {
    borderRadius: 4,
    minHeight: 46,
    paddingVertical: 12,
    paddingHorizontal: 18,
    alignItems: 'center',
    justifyContent: 'center',
  },
  btnSecondary: {
    backgroundColor: colors.accentYellow,
  },
  btnDanger: {
    backgroundColor: colors.white,
    borderWidth: 1,
    borderColor: colors.border,
  },
  btnOutline: {
    backgroundColor: colors.white,
    borderWidth: 1,
    borderColor: colors.violetPrimary,
  },
  btnInner: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
  },
  btnText: {
    fontSize: 14,
    fontWeight: '700',
    letterSpacing: 0.3,
  },
  inputLabel: {
    color: colors.textSecondary,
    fontSize: 12,
    fontWeight: '600',
    marginBottom: 6,
  },
  inputWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.white,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 4,
    paddingHorizontal: 13,
  },
  inputField: {
    flex: 1,
    color: colors.text,
    fontSize: 14,
    paddingVertical: 12,
  },
  errorRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: 5,
  },
  inputError: {
    color: colors.rose,
    fontSize: 12,
    fontWeight: '600',
    flex: 1,
  },
  badge: {
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: 3,
    alignSelf: 'flex-start',
  },
  badgeText: {
    fontSize: 10,
    fontWeight: '800',
    letterSpacing: 0.4,
  },
  emptyCard: {
    alignItems: 'center',
    paddingVertical: 34,
  },
  emptyIconCircle: {
    width: 60,
    height: 60,
    borderRadius: 30,
    backgroundColor: colors.lavenderTint,
    alignItems: 'center',
    justifyContent: 'center',
  },
  emptyTitle: {
    color: colors.text,
    fontSize: 16,
    fontWeight: '800',
    marginTop: 12,
  },
  emptySubtitle: {
    color: colors.textMuted,
    fontSize: 13,
    textAlign: 'center',
    marginTop: 4,
    paddingHorizontal: 16,
  },
  menuRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingVertical: 12,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  menuIconWell: {
    width: 36,
    height: 36,
    borderRadius: 8,
    backgroundColor: colors.lavenderTint,
    alignItems: 'center',
    justifyContent: 'center',
  },
  menuTitle: {
    color: colors.text,
    fontSize: 14,
    fontWeight: '700',
  },
  menuSubtitle: {
    color: colors.textMuted,
    fontSize: 11,
    marginTop: 1,
  },
});
