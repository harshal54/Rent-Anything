import React, { useEffect, useRef, useState } from 'react';
import {
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { NativeStackScreenProps } from '@react-navigation/native-stack';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { extractErrorMessage } from '../../api/client';
import { AuroraButton, GlassCard } from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { colors, gradients, radius } from '../../theme/tokens';

export const VerifyOtpScreen: React.FC<NativeStackScreenProps<any, 'VerifyOtp'>> = ({
  route,
  navigation,
}) => {
  const { verifyOtp, resendOtp } = useAuth();
  const { showAlert } = useAppAlert();
  const email: string = route.params?.email || '';
  const inputRef = useRef<React.ComponentRef<typeof TextInput>>(null);
  const [otp, setOtp] = useState('');
  const [focused, setFocused] = useState(false);
  const [otpError, setOtpError] = useState('');
  const [loading, setLoading] = useState(false);
  const [resending, setResending] = useState(false);
  const [cooldown, setCooldown] = useState(45);

  useEffect(() => {
    if (cooldown <= 0) return;
    const timer = setTimeout(() => setCooldown((c) => c - 1), 1000);
    return () => clearTimeout(timer);
  }, [cooldown]);

  const handleVerify = async () => {
    const clean = otp.replace(/\D/g, '');
    if (clean.length !== 6) {
      setOtpError('Please enter the full 6-digit verification code.');
      return;
    }
    setOtpError('');
    setLoading(true);
    try {
      await verifyOtp(email, clean);
    } catch (err) {
      setOtpError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  };

  const handleResend = async () => {
    if (cooldown > 0) return;
    setResending(true);
    try {
      await resendOtp(email);
      setCooldown(45);
      setOtpError('');
      showAlert('OTP Sent', `A fresh 6-digit OTP was sent to ${email}.`, 'success');
    } catch (err) {
      showAlert('Resend Failed', extractErrorMessage(err), 'error');
    } finally {
      setResending(false);
    }
  };

  const digits = otp.padEnd(6, ' ').slice(0, 6).split('');

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <KeyboardAvoidingView
        style={{ flex: 1 }}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <ScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled">
          <LinearGradient colors={gradients.heroSplash} style={styles.heroHeader}>
            <TouchableOpacity onPress={() => navigation.goBack()} style={styles.backBtn}>
              <Ionicons name="arrow-back" size={20} color={colors.white} />
            </TouchableOpacity>
            <View style={styles.mailCircle}>
              <Ionicons name="mail-open-outline" size={30} color={colors.white} />
            </View>
            <Text style={styles.heroTitle}>Verify Your Email</Text>
            <Text style={styles.heroSub}>Sent 6-digit OTP to {email}</Text>
          </LinearGradient>

          <View style={styles.formWrap}>
            <GlassCard style={styles.sheetCard}>
              <Text style={styles.helper}>
                Enter the 6-digit code from your inbox (valid for 10 minutes).
              </Text>

              <Pressable style={styles.otpWrap} onPress={() => inputRef.current?.focus()}>
                <View style={styles.otpBoxesRow}>
                  {digits.map((d, idx) => {
                    const isFilled = d !== ' ';
                    const isActive = focused && idx === Math.min(otp.length, 5);
                    return (
                      <View
                        key={idx}
                        style={[
                          styles.otpBox,
                          isFilled && styles.otpBoxFilled,
                          isActive && styles.otpBoxActive,
                          otpError ? { borderColor: colors.rose, backgroundColor: '#FFF5F6' } : null,
                        ]}
                      >
                        <Text style={styles.otpDigit}>{d.trim()}</Text>
                      </View>
                    );
                  })}
                </View>

                <TextInput
                  ref={inputRef}
                  style={styles.hiddenOverlayInput}
                  keyboardType="number-pad"
                  textContentType="oneTimeCode"
                  autoComplete="one-time-code"
                  maxLength={6}
                  caretHidden
                  value={otp}
                  onFocus={() => setFocused(true)}
                  onBlur={() => setFocused(false)}
                  onChangeText={(txt) => {
                    setOtp(txt.replace(/\D/g, '').slice(0, 6));
                    if (otpError) setOtpError('');
                  }}
                  autoFocus
                />
              </Pressable>

              {otpError ? (
                <View style={styles.errRow}>
                  <Ionicons name="alert-circle" size={14} color={colors.rose} />
                  <Text style={styles.errText}>{otpError}</Text>
                </View>
              ) : null}

              <AuroraButton
                title="Verify & Continue"
                icon="checkmark-circle-outline"
                loading={loading}
                onPress={handleVerify}
              />

              <TouchableOpacity
                onPress={handleResend}
                disabled={cooldown > 0 || resending}
                style={styles.resendBtn}
              >
                <Text style={[styles.resendText, cooldown > 0 && { color: colors.textDim }]}>
                  {resending
                    ? 'Sending new OTP...'
                    : cooldown > 0
                      ? `Resend OTP in ${cooldown}s`
                      : 'Resend 6-digit OTP'}
                </Text>
              </TouchableOpacity>
            </GlassCard>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  heroHeader: {
    paddingTop: 56,
    paddingBottom: 52,
    paddingHorizontal: 20,
    borderBottomLeftRadius: 34,
    borderBottomRightRadius: 34,
    alignItems: 'center',
  },
  backBtn: {
    position: 'absolute',
    top: 52,
    left: 20,
    width: 36,
    height: 36,
    borderRadius: 18,
    backgroundColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mailCircle: {
    width: 62,
    height: 62,
    borderRadius: 22,
    backgroundColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 12,
  },
  heroTitle: { color: colors.white, fontSize: 24, fontWeight: '800' },
  heroSub: { color: colors.violetSoftText, fontSize: 13, marginTop: 4, textAlign: 'center' },
  formWrap: { paddingHorizontal: 18, marginTop: -24 },
  sheetCard: { padding: 20, borderRadius: radius.lg },
  helper: { color: colors.textMuted, fontSize: 13, textAlign: 'center', marginBottom: 18 },
  otpWrap: { position: 'relative', marginBottom: 16 },
  otpBoxesRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 },
  otpBox: {
    flex: 1,
    height: 54,
    borderRadius: radius.sm,
    borderWidth: 1.5,
    borderColor: colors.lavenderBorder,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
    justifyContent: 'center',
  },
  otpBoxFilled: {
    borderColor: colors.violetPrimary,
    backgroundColor: colors.lavenderTint,
  },
  otpBoxActive: {
    borderColor: colors.violetBright,
    borderWidth: 2,
  },
  otpDigit: { color: colors.violetPrimary, fontSize: 22, fontWeight: '800' },
  hiddenOverlayInput: {
    position: 'absolute',
    top: 0,
    right: 0,
    bottom: 0,
    left: 0,
    opacity: 0.01,
    color: 'transparent',
    backgroundColor: 'transparent',
  },
  errRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 5,
    marginBottom: 14,
  },
  errText: { color: colors.rose, fontSize: 12, fontWeight: '600' },
  resendBtn: { alignItems: 'center', marginTop: 16 },
  resendText: { color: colors.violetPrimary, fontWeight: '700', fontSize: 13 },
});
