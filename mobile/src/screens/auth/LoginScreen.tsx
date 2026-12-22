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
import { extractErrorMessage, extractFieldErrors } from '../../api/client';
import { AuroraButton, GlassCard, GlassInput } from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { colors, gradients, radius } from '../../theme/tokens';

export const LoginScreen: React.FC<NativeStackScreenProps<any, 'Login'>> = ({ navigation }) => {
  const { login } = useAuth();
  const { showAlert } = useAppAlert();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [loading, setLoading] = useState(false);

  const clearError = (key: string) =>
    setErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));

  const handleLogin = async () => {
    const nextErrors: Record<string, string> = {};
    if (!email.trim()) nextErrors.email = 'Email address is required.';
    else if (!/\S+@\S+\.\S+/.test(email.trim())) nextErrors.email = 'Enter a valid email address.';
    if (!password) nextErrors.password = 'Password is required.';

    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    setErrors({});
    setLoading(true);
    try {
      const res = await login(email, password);
      if (res.otpRequired) {
        navigation.navigate('VerifyOtp', { email: res.email || email.trim() });
      }
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) {
        setErrors(fieldErrs);
      } else {
        showAlert('Sign In Failed', extractErrorMessage(err), 'error');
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
        <ScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled">
          <LinearGradient colors={gradients.heroSplash} style={styles.heroHeader}>
            <Image source={require('../../../assets/brand-mobile.png')} style={styles.brandLogo} />
            <Text style={styles.heroBrand}>Rent Anything</Text>
            <Text style={styles.heroSub}>Discover. Rent. Live Better.</Text>
          </LinearGradient>

          <View style={styles.formWrap}>
            <GlassCard style={styles.sheetCard}>
              <Text style={styles.sheetTitle}>Welcome Back</Text>
              <Text style={styles.sheetSub}>Sign in to your Buyer or Owner account</Text>

              <GlassInput
                label="Email Address"
                required
                icon="mail-outline"
                placeholder="you@example.com"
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
                label="Password"
                required
                icon="lock-closed-outline"
                placeholder="••••••••"
                secureTextEntry
                value={password}
                error={errors.password}
                onChangeText={(t) => {
                  setPassword(t);
                  clearError('password');
                }}
              />

              <TouchableOpacity
                onPress={() => navigation.navigate('ForgotPassword')}
                style={styles.forgotWrap}
              >
                <Text style={styles.linkText}>Forgot password?</Text>
              </TouchableOpacity>

              <AuroraButton
                title="Sign In"
                icon="arrow-forward"
                loading={loading}
                onPress={handleLogin}
              />
            </GlassCard>

            <View style={styles.footerRow}>
              <Text style={styles.footerMuted}>New to RentAnything? </Text>
              <TouchableOpacity onPress={() => navigation.navigate('Signup')}>
                <Text style={styles.linkTextBold}>Create Account</Text>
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
    paddingTop: 64,
    paddingBottom: 56,
    paddingHorizontal: 24,
    borderBottomLeftRadius: 34,
    borderBottomRightRadius: 34,
    alignItems: 'center',
  },
  brandLogo: {
    width: 76,
    height: 76,
    borderRadius: 20,
    marginBottom: 14,
  },
  heroBrand: { color: colors.white, fontSize: 28, fontWeight: '800' },
  heroSub: { color: colors.violetSoftText, fontSize: 13, marginTop: 4 },
  formWrap: { paddingHorizontal: 20, marginTop: -28, paddingBottom: 32 },
  sheetCard: { padding: 20, borderRadius: radius.lg },
  sheetTitle: { color: colors.text, fontSize: 22, fontWeight: '800' },
  sheetSub: { color: colors.textMuted, fontSize: 13, marginTop: 2, marginBottom: 18 },
  forgotWrap: { alignSelf: 'flex-end', marginBottom: 18 },
  linkText: { color: colors.violetPrimary, fontSize: 13, fontWeight: '700' },
  linkTextBold: { color: colors.violetPrimary, fontSize: 14, fontWeight: '800' },
  footerRow: { flexDirection: 'row', justifyContent: 'center', marginTop: 22 },
  footerMuted: { color: colors.textMuted, fontSize: 14 },
});
