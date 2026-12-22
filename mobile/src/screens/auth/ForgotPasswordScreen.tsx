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
import { apiRequest, extractErrorMessage, extractFieldErrors } from '../../api/client';
import { AuroraButton, GlassCard, GlassInput } from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { colors, gradients, radius } from '../../theme/tokens';

export const ForgotPasswordScreen: React.FC<NativeStackScreenProps<any, 'ForgotPassword'>> = ({
  navigation,
}) => {
  const { showAlert } = useAppAlert();
  const otpInputRef = useRef<React.ComponentRef<typeof TextInput>>(null);
  const [email, setEmail] = useState('');
  const [otp, setOtp] = useState('');
  const [otpFocused, setOtpFocused] = useState(false);
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [step, setStep] = useState<'request' | 'reset'>('request');
  const [loading, setLoading] = useState(false);
  const [resending, setResending] = useState(false);
  const [cooldown, setCooldown] = useState(0);

  useEffect(() => {
    if (cooldown <= 0) return;
    const t = setTimeout(() => setCooldown((c) => c - 1), 1000);
    return () => clearTimeout(t);
  }, [cooldown]);

  const clearError = (key: string) =>
    setErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));

  const handleRequestOtp = async () => {
    if (!email.trim()) {
      setErrors({ email: 'Email address is required.' });
      return;
    }
    setErrors({});
    setLoading(true);
    try {
      const res = await apiRequest<{ message: string }>('/forgot-password', {
        method: 'POST',
        skipAuth: true,
        body: { email: email.trim() },
      });
      setCooldown(45);
      showAlert('OTP Sent', res.message || 'Check your email for the 6-digit reset OTP.', 'success');
      setStep('reset');
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('Error', extractErrorMessage(err), 'error');
    } finally {
      setLoading(false);
    }
  };

  const handleResendOtp = async () => {
    if (cooldown > 0 || !email.trim()) return;
    setResending(true);
    try {
      const res = await apiRequest<{ message: string }>('/forgot-password', {
        method: 'POST',
        skipAuth: true,
        body: { email: email.trim() },
      });
      setCooldown(45);
      clearError('otp');
      showAlert('OTP Sent', res.message || 'A fresh 6-digit reset OTP has been emailed.', 'success');
    } catch (err) {
      showAlert('Resend Failed', extractErrorMessage(err), 'error');
    } finally {
      setResending(false);
    }
  };

  const handleReset = async () => {
    const cleanOtp = otp.replace(/\D/g, '');
    const nextErrors: Record<string, string> = {};
    if (cleanOtp.length !== 6) nextErrors.otp = 'Enter the 6-digit OTP from your email.';
    if (!password) nextErrors.password = 'New password is required.';
    if (!confirmPassword) nextErrors.password_confirmation = 'Please confirm your password.';
    else if (password !== confirmPassword) {
      nextErrors.password_confirmation = 'Passwords do not match.';
    }

    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    setErrors({});
    setLoading(true);
    try {
      await apiRequest('/reset-password', {
        method: 'POST',
        skipAuth: true,
        body: {
          email: email.trim(),
          otp: cleanOtp,
          token: cleanOtp,
          password,
          password_confirmation: confirmPassword,
        },
      });
      showAlert('Password Reset', 'Your password has been updated. Please sign in.', 'success', [
        { text: 'Sign In', onPress: () => navigation.navigate('Login') },
      ]);
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (fieldErrs.token && !fieldErrs.otp) {
        fieldErrs.otp = fieldErrs.token;
      }
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('Reset Failed', extractErrorMessage(err), 'error');
    } finally {
      setLoading(false);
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
        <ScrollView contentContainerStyle={{ flexGrow: 1, paddingBottom: 32 }} keyboardShouldPersistTaps="handled">
          <LinearGradient colors={gradients.headerPurple} style={styles.heroHeader}>
            <TouchableOpacity onPress={() => navigation.goBack()} style={styles.backBtn}>
              <Ionicons name="arrow-back" size={20} color={colors.white} />
            </TouchableOpacity>
            <Text style={styles.heroTitle}>Reset Password</Text>
            <Text style={styles.heroSub}>Recover your Buyer or Owner account with Email OTP.</Text>
          </LinearGradient>

          <View style={styles.formWrap}>
            <GlassCard style={styles.sheetCard}>
              <GlassInput
                label="Email Address"
                required
                icon="mail-outline"
                autoCapitalize="none"
                keyboardType="email-address"
                editable={step === 'request'}
                value={email}
                error={errors.email}
                onChangeText={(t) => {
                  setEmail(t);
                  clearError('email');
                }}
              />
              {step === 'request' ? (
                <AuroraButton title="Send Reset OTP" icon="mail-outline" loading={loading} onPress={handleRequestOtp} />
              ) : (
                <>
                  <Text style={styles.otpLabel}>
                    6-Digit OTP from Email <Text style={{ color: colors.rose }}>*</Text>
                  </Text>
                  <Pressable style={styles.otpWrap} onPress={() => otpInputRef.current?.focus()}>
                    <View style={styles.otpBoxesRow}>
                      {digits.map((d, idx) => {
                        const isFilled = d !== ' ';
                        const isActive = otpFocused && idx === Math.min(otp.length, 5);
                        return (
                          <View
                            key={idx}
                            style={[
                              styles.otpBox,
                              isFilled && styles.otpBoxFilled,
                              isActive && styles.otpBoxActive,
                              errors.otp ? { borderColor: colors.rose, backgroundColor: '#FFF5F6' } : null,
                            ]}
                          >
                            <Text style={styles.otpDigit}>{d.trim()}</Text>
                          </View>
                        );
                      })}
                    </View>
                    <TextInput
                      ref={otpInputRef}
                      style={styles.hiddenOverlayInput}
                      keyboardType="number-pad"
                      textContentType="oneTimeCode"
                      autoComplete="one-time-code"
                      maxLength={6}
                      caretHidden
                      value={otp}
                      onFocus={() => setOtpFocused(true)}
                      onBlur={() => setOtpFocused(false)}
                      onChangeText={(txt) => {
                        setOtp(txt.replace(/\D/g, '').slice(0, 6));
                        clearError('otp');
                      }}
                    />
                  </Pressable>
                  {errors.otp ? (
                    <View style={styles.errRow}>
                      <Ionicons name="alert-circle" size={13} color={colors.rose} />
                      <Text style={styles.errText}>{errors.otp}</Text>
                    </View>
                  ) : null}

                  <TouchableOpacity
                    onPress={handleResendOtp}
                    disabled={cooldown > 0 || resending}
                    style={styles.resendWrap}
                  >
                    <Text style={[styles.resendTxt, cooldown > 0 && { color: colors.textDim }]}>
                      {resending
                        ? 'Sending new OTP...'
                        : cooldown > 0
                          ? `Resend OTP in ${cooldown}s`
                          : 'Resend 6-digit OTP'}
                    </Text>
                  </TouchableOpacity>

                  <GlassInput
                    label="New Password"
                    required
                    icon="lock-closed-outline"
                    secureTextEntry
                    value={password}
                    error={errors.password}
                    onChangeText={(t) => {
                      setPassword(t);
                      clearError('password');
                    }}
                  />
                  <GlassInput
                    label="Confirm New Password"
                    required
                    icon="shield-checkmark-outline"
                    secureTextEntry
                    value={confirmPassword}
                    error={errors.password_confirmation}
                    onChangeText={(t) => {
                      setConfirmPassword(t);
                      clearError('password_confirmation');
                    }}
                  />
                  <AuroraButton title="Confirm Password Reset" icon="checkmark-circle-outline" loading={loading} onPress={handleReset} />
                </>
              )}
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
    paddingBottom: 48,
    paddingHorizontal: 20,
    borderBottomLeftRadius: 34,
    borderBottomRightRadius: 34,
  },
  backBtn: {
    width: 36,
    height: 36,
    borderRadius: 18,
    backgroundColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 14,
  },
  heroTitle: { color: colors.white, fontSize: 25, fontWeight: '800' },
  heroSub: { color: colors.violetSoftText, fontSize: 13, marginTop: 4 },
  formWrap: { paddingHorizontal: 18, marginTop: -24 },
  sheetCard: { padding: 20, borderRadius: radius.lg },
  otpLabel: {
    color: colors.textSecondary,
    fontSize: 12,
    fontWeight: '600',
    marginBottom: 8,
  },
  otpWrap: { position: 'relative', marginBottom: 6 },
  otpBoxesRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 },
  otpBox: {
    flex: 1,
    height: 50,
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
  otpDigit: { color: colors.violetPrimary, fontSize: 20, fontWeight: '800' },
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
  errRow: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4, marginBottom: 6 },
  errText: { color: colors.rose, fontSize: 12, fontWeight: '600', flex: 1 },
  resendWrap: { alignSelf: 'flex-end', marginBottom: 14, marginTop: 4 },
  resendTxt: { color: colors.violetPrimary, fontSize: 12, fontWeight: '700' },
});
