import React, { useState } from 'react';
import {
  Image,
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { NativeStackScreenProps } from '@react-navigation/native-stack';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { extractErrorMessage, extractFieldErrors } from '../../api/client';
import { AuroraButton, GlassCard, GlassInput } from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { colors, gradients, radius } from '../../theme/tokens';
import { ActiveRole } from '../../types/models';

export const SignupScreen: React.FC<NativeStackScreenProps<any, 'Signup'>> = ({ navigation }) => {
  const { register } = useAuth();
  const { showAlert } = useAppAlert();
  const [role, setRole] = useState<ActiveRole>('buyer');
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [mobile, setMobile] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [loading, setLoading] = useState(false);

  const clearError = (key: string) =>
    setErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));

  const handleSignup = async () => {
    const nextErrors: Record<string, string> = {};
    if (!name.trim()) nextErrors.name = 'Full name is required.';
    if (!email.trim()) nextErrors.email = 'Email address is required.';
    else if (!/\S+@\S+\.\S+/.test(email.trim())) nextErrors.email = 'Enter a valid email address.';
    if (!mobile.trim()) nextErrors.mobile = 'Mobile number is required.';
    if (!password) nextErrors.password = 'Password is required.';
    else if (password.length < 8) nextErrors.password = 'Password must be at least 8 characters.';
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
      const res = await register({
        name: name.trim(),
        email: email.trim(),
        mobile: mobile.trim(),
        password,
        password_confirmation: confirmPassword,
        role,
      });
      navigation.navigate('VerifyOtp', { email: res.email });
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) {
        setErrors(fieldErrs);
      } else {
        showAlert('Registration Failed', extractErrorMessage(err), 'error');
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <KeyboardAvoidingView
        style={{ flex: 1 }}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <ScrollView contentContainerStyle={{ flexGrow: 1, paddingBottom: 36 }} keyboardShouldPersistTaps="handled">
          <LinearGradient colors={gradients.headerPurple} style={styles.heroHeader}>
            <TouchableOpacity onPress={() => navigation.goBack()} style={styles.backBtn}>
              <Ionicons name="arrow-back" size={20} color={colors.white} />
            </TouchableOpacity>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
              <Image
                source={require('../../../assets/brand-mobile.png')}
                style={{ width: 46, height: 46, borderRadius: 12 }}
              />
              <View>
                <Text style={styles.heroBrand}>Join Rent Anything</Text>
                <Text style={styles.heroSub}>Instant 6-digit Email OTP verification</Text>
              </View>
            </View>
          </LinearGradient>

          <View style={styles.formWrap}>
            <GlassCard style={styles.sheetCard}>
              <Text style={styles.rolePrompt}>Choose Account Type</Text>
              <View style={styles.roleRow}>
                {(['buyer', 'owner'] as ActiveRole[]).map((r) => {
                  const active = role === r;
                  return (
                    <TouchableOpacity
                      key={r}
                      onPress={() => setRole(r)}
                      style={[styles.rolePill, active && styles.rolePillActive]}
                    >
                      <Ionicons
                        name={r === 'buyer' ? 'bag-handle' : 'storefront'}
                        size={17}
                        color={active ? colors.white : colors.violetPrimary}
                      />
                      <Text style={[styles.roleText, active && styles.roleTextActive]}>
                        {r === 'buyer' ? 'Rent (Buyer)' : 'Earn (Owner)'}
                      </Text>
                    </TouchableOpacity>
                  );
                })}
              </View>

              <GlassInput
                label="Full Name"
                required
                icon="person-outline"
                placeholder="Aarav Sharma"
                value={name}
                error={errors.name}
                onChangeText={(t) => {
                  setName(t);
                  clearError('name');
                }}
              />
              <GlassInput
                label="Email Address"
                required
                icon="mail-outline"
                placeholder="aarav@example.com"
                autoCapitalize="none"
                keyboardType="email-address"
                value={email}
                error={errors.email}
                onChangeText={(t) => {
                  setEmail(t);
                  clearError('email');
                }}
              />
              <GlassInput
                label="Mobile Number"
                required
                icon="call-outline"
                placeholder="+919876543210"
                keyboardType="phone-pad"
                value={mobile}
                error={errors.mobile}
                onChangeText={(t) => {
                  setMobile(t);
                  clearError('mobile');
                }}
              />
              <GlassInput
                label="Password"
                required
                icon="lock-closed-outline"
                placeholder="StrongPass@123"
                secureTextEntry
                value={password}
                error={errors.password}
                onChangeText={(t) => {
                  setPassword(t);
                  clearError('password');
                }}
              />
              <GlassInput
                label="Confirm Password"
                required
                icon="shield-checkmark-outline"
                placeholder="StrongPass@123"
                secureTextEntry
                value={confirmPassword}
                error={errors.password_confirmation}
                onChangeText={(t) => {
                  setConfirmPassword(t);
                  clearError('password_confirmation');
                }}
              />

              <AuroraButton
                title="Send 6-Digit Email OTP"
                icon="paper-plane-outline"
                loading={loading}
                onPress={handleSignup}
              />
            </GlassCard>

            <View style={styles.footerRow}>
              <Text style={styles.footerMuted}>Already have an account? </Text>
              <TouchableOpacity onPress={() => navigation.navigate('Login')}>
                <Text style={styles.linkTextBold}>Sign In</Text>
              </TouchableOpacity>
            </View>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  heroHeader: {
    paddingTop: 54,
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
  heroBrand: { color: colors.white, fontSize: 25, fontWeight: '800' },
  heroSub: { color: colors.violetSoftText, fontSize: 13, marginTop: 4 },
  formWrap: { paddingHorizontal: 18, marginTop: -24 },
  sheetCard: { padding: 18, borderRadius: radius.lg },
  rolePrompt: { color: colors.textSecondary, fontSize: 12, fontWeight: '700', marginBottom: 8 },
  roleRow: {
    flexDirection: 'row',
    backgroundColor: colors.surfaceMuted,
    padding: 4,
    borderRadius: radius.pill,
    marginBottom: 16,
  },
  rolePill: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    paddingVertical: 10,
    borderRadius: radius.pill,
  },
  rolePillActive: { backgroundColor: colors.violetPrimary },
  roleText: { color: colors.textSecondary, fontWeight: '700', fontSize: 13 },
  roleTextActive: { color: colors.white },
  footerRow: { flexDirection: 'row', justifyContent: 'center', marginTop: 18 },
  footerMuted: { color: colors.textMuted, fontSize: 14 },
  linkTextBold: { color: colors.violetPrimary, fontSize: 14, fontWeight: '800' },
});
