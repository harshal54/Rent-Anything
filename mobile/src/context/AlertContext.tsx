import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import {
  Animated,
  Easing,
  Modal,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { cardShadow, colors, gradients, radius } from '../theme/tokens';

export type AlertTone = 'info' | 'success' | 'warning' | 'error';

export interface AlertAction {
  text: string;
  style?: 'default' | 'cancel' | 'destructive';
  onPress?: () => void;
}

interface AlertOptions {
  title: string;
  message: string;
  tone?: AlertTone;
  actions?: AlertAction[];
}

interface AlertContextValue {
  showAlert: (
    title: string,
    message: string,
    tone?: AlertTone,
    actions?: AlertAction[]
  ) => void;
}

const AlertContext = createContext<AlertContextValue | null>(null);

export const AlertProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [state, setState] = useState<AlertOptions | null>(null);
  const scaleAnim = useRef(new Animated.Value(0.84)).current;
  const opacityAnim = useRef(new Animated.Value(0)).current;
  const iconScale = useRef(new Animated.Value(0.5)).current;

  const showAlert = useCallback(
    (title: string, message: string, tone?: AlertTone, actions?: AlertAction[]) => {
      const inferred: AlertTone =
        tone ??
        (/fail|error|invalid|unable|denied|blocked/i.test(title)
          ? 'error'
          : /success|approved|paid|updated|saved|verified|submitted|thank|sent|extended|cancelled/i.test(
                title
              )
            ? 'success'
            : /offline|required|permission|unavailable|missing/i.test(title)
              ? 'warning'
              : 'info');

      setState({ title, message, tone: inferred, actions });
    },
    []
  );

  useEffect(() => {
    if (!state) return;
    scaleAnim.setValue(0.84);
    opacityAnim.setValue(0);
    iconScale.setValue(0.5);

    Animated.parallel([
      Animated.timing(opacityAnim, {
        toValue: 1,
        duration: 200,
        easing: Easing.out(Easing.cubic),
        useNativeDriver: true,
      }),
      Animated.spring(scaleAnim, {
        toValue: 1,
        friction: 6,
        tension: 90,
        useNativeDriver: true,
      }),
      Animated.spring(iconScale, {
        toValue: 1,
        friction: 5,
        tension: 110,
        delay: 70,
        useNativeDriver: true,
      }),
    ]).start();
  }, [state, scaleAnim, opacityAnim, iconScale]);

  const dismiss = (cb?: () => void) => {
    Animated.parallel([
      Animated.timing(opacityAnim, {
        toValue: 0,
        duration: 140,
        useNativeDriver: true,
      }),
      Animated.timing(scaleAnim, {
        toValue: 0.9,
        duration: 140,
        useNativeDriver: true,
      }),
    ]).start(() => {
      setState(null);
      cb?.();
    });
  };

  const tone = state?.tone ?? 'info';
  const iconMap: Record<AlertTone, { name: keyof typeof Ionicons.glyphMap; bg: string; fg: string }> = {
    success: { name: 'checkmark-circle', bg: colors.navySoftTint, fg: colors.navyMid },
    error: { name: 'close-circle', bg: '#FDECEF', fg: colors.rose },
    warning: { name: 'alert-circle', bg: colors.lavenderTint, fg: colors.violetDark },
    info: { name: 'sparkles', bg: colors.lavenderTint, fg: colors.violetPrimary },
  };
  const meta = iconMap[tone];
  const actions: AlertAction[] = state?.actions?.length ? state.actions : [{ text: 'OK' }];

  return (
    <AlertContext.Provider value={{ showAlert }}>
      {children}
      <Modal visible={Boolean(state)} transparent animationType="none" statusBarTranslucent>
        <Animated.View style={[styles.backdrop, { opacity: opacityAnim }]}>
          <Animated.View
            style={[
              styles.dialogCard,
              { opacity: opacityAnim, transform: [{ scale: scaleAnim }] },
            ]}
          >
            <Animated.View
              style={[
                styles.iconCircle,
                { backgroundColor: meta.bg, transform: [{ scale: iconScale }] },
              ]}
            >
              <Ionicons name={meta.name} size={34} color={meta.fg} />
            </Animated.View>

            <Text style={styles.title}>{state?.title}</Text>
            <Text style={styles.message}>{state?.message}</Text>

            <View style={styles.actionsRow}>
              {actions.map((act, idx) => {
                const isCancel = act.style === 'cancel';
                const isDestructive = act.style === 'destructive';
                if (isCancel) {
                  return (
                    <TouchableOpacity
                      key={idx}
                      activeOpacity={0.85}
                      onPress={() => dismiss(act.onPress)}
                      style={[styles.btnOutline, { flex: 1 }]}
                    >
                      <Text style={styles.btnOutlineTxt}>{act.text}</Text>
                    </TouchableOpacity>
                  );
                }
                if (isDestructive) {
                  return (
                    <TouchableOpacity
                      key={idx}
                      activeOpacity={0.85}
                      onPress={() => dismiss(act.onPress)}
                      style={[styles.btnDanger, { flex: 1 }]}
                    >
                      <Text style={styles.btnSolidTxt}>{act.text}</Text>
                    </TouchableOpacity>
                  );
                }
                return (
                  <TouchableOpacity
                    key={idx}
                    activeOpacity={0.88}
                    onPress={() => dismiss(act.onPress)}
                    style={{ flex: 1, borderRadius: radius.pill, overflow: 'hidden' }}
                  >
                    <LinearGradient
                      colors={gradients.ctaViolet}
                      start={{ x: 0, y: 0 }}
                      end={{ x: 1, y: 0 }}
                      style={styles.btnGradient}
                    >
                      <Text style={styles.btnSolidTxt}>{act.text}</Text>
                    </LinearGradient>
                  </TouchableOpacity>
                );
              })}
            </View>
          </Animated.View>
        </Animated.View>
      </Modal>
    </AlertContext.Provider>
  );
};

export function useAppAlert(): AlertContextValue {
  const ctx = useContext(AlertContext);
  if (!ctx) throw new Error('useAppAlert must be used inside AlertProvider');
  return ctx;
}

const styles = StyleSheet.create({
  backdrop: {
    flex: 1,
    backgroundColor: 'rgba(0, 0, 0, 0.5)',
    justifyContent: 'center',
    alignItems: 'center',
    padding: 24,
  },
  dialogCard: {
    width: '100%',
    maxWidth: 360,
    backgroundColor: colors.white,
    borderRadius: 26,
    padding: 24,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.lavenderBorder,
    ...cardShadow,
  },
  iconCircle: {
    width: 68,
    height: 68,
    borderRadius: 34,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 14,
  },
  title: {
    color: colors.text,
    fontSize: 19,
    fontWeight: '800',
    textAlign: 'center',
  },
  message: {
    color: colors.textSecondary,
    fontSize: 13.5,
    lineHeight: 20,
    textAlign: 'center',
    marginTop: 8,
    marginBottom: 20,
  },
  actionsRow: {
    flexDirection: 'row',
    gap: 10,
    width: '100%',
  },
  btnGradient: {
    paddingVertical: 13,
    alignItems: 'center',
    justifyContent: 'center',
  },
  btnDanger: {
    backgroundColor: colors.rose,
    borderRadius: radius.pill,
    paddingVertical: 13,
    alignItems: 'center',
    justifyContent: 'center',
  },
  btnOutline: {
    backgroundColor: colors.surfaceMuted,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    paddingVertical: 13,
    alignItems: 'center',
    justifyContent: 'center',
  },
  btnSolidTxt: {
    color: colors.white,
    fontSize: 14,
    fontWeight: '800',
  },
  btnOutlineTxt: {
    color: colors.textSecondary,
    fontSize: 14,
    fontWeight: '700',
  },
});
