import React, { useEffect, useState } from 'react';
import { Image, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage, extractFieldErrors } from '../../api/client';
import { AuroraButton, GlassCard, GlassInput, MenuRow, StatusBadge } from '../../components/UI';
import { resolveMediaUrl } from '../../config/env';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { colors, gradients, radius } from '../../theme/tokens';
import { OwnerVerification } from '../../types/models';

export const OwnerProfileScreen: React.FC = () => {
  const { user, refreshUser, switchRole, logout } = useAuth();
  const { showAlert } = useAppAlert();
  const [ownerName, setOwnerName] = useState(user?.name || '');
  const [ownerMobile, setOwnerMobile] = useState(user?.mobile || '');
  const [businessName, setBusinessName] = useState(user?.owner_profile?.business_name || '');
  const [address, setAddress] = useState(
    user?.owner_profile?.address_line || user?.owner_profile?.address || ''
  );
  const [city, setCity] = useState(user?.owner_profile?.city || '');
  const [bankName, setBankName] = useState(user?.owner_profile?.bank_account_name || '');
  const [bankNumber, setBankNumber] = useState('');
  const [bankIfsc, setBankIfsc] = useState(user?.owner_profile?.bank_ifsc || '');
  const [upiId, setUpiId] = useState(user?.owner_profile?.upi_id || '');

  const [docType, setDocType] = useState<'pan' | 'aadhaar' | 'passport'>('pan');
  const [docNumber, setDocNumber] = useState('');
  const [frontFile, setFrontFile] = useState<{ uri: string; name: string; type: string } | null>(null);
  const [verifications, setVerifications] = useState<OwnerVerification[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  const clearError = (key: string) =>
    setErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));

  useEffect(() => {
    (async () => {
      try {
        const res = await apiRequest<{ verifications: OwnerVerification[] }>('/owner/onboarding');
        setVerifications(res.verifications || []);
      } catch {
        // Ignore
      }
    })();
  }, []);

  const saveOwnerProfile = async () => {
    setBusy(true);
    try {
      await apiRequest('/owner/profile', {
        method: 'PUT',
        body: {
          business_name: businessName.trim() || undefined,
          address: address.trim() || undefined,
          city: city.trim() || undefined,
          bank_account_name: bankName.trim() || undefined,
          bank_account_number: bankNumber.trim() || undefined,
          bank_ifsc: bankIfsc.trim() || undefined,
          upi_id: upiId.trim() || undefined,
        },
      });
      await refreshUser();
      showAlert('Saved', 'Owner profile & payout bank details updated.', 'success');
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('Save Failed', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const pickOwnerAvatar = async (useCamera: boolean) => {
    const perm = useCamera
      ? await ImagePicker.requestCameraPermissionsAsync()
      : await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) {
      showAlert('Permission Needed', 'Camera/Gallery permission is required to upload a profile picture.', 'warning');
      return;
    }
    const res = useCamera
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], allowsEditing: true, aspect: [1, 1], quality: 0.85 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsEditing: true, aspect: [1, 1], quality: 0.85 });

    if (res.canceled || !res.assets[0]) return;
    const asset = res.assets[0];
    setBusy(true);
    try {
      const form = new FormData();
      form.append('avatar', {
        uri: asset.uri,
        name: asset.fileName || `avatar-${Date.now()}.jpg`,
        type: asset.mimeType || 'image/jpeg',
      } as any);
      await apiRequest('/profile/avatar', {
        method: 'POST',
        body: form,
        isMultipart: true,
      });
      await refreshUser();
      showAlert('Updated', 'Profile picture updated.', 'success');
    } catch (err) {
      showAlert('Upload Failed', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const saveAccountDetails = async () => {
    const nextErrors: Record<string, string> = {};
    if (!ownerName.trim()) nextErrors.name = 'Full name is required.';
    if (!ownerMobile.trim()) nextErrors.mobile = 'Mobile number is required.';
    if (Object.keys(nextErrors).length > 0) {
      setErrors((prev) => ({ ...prev, ...nextErrors }));
      return;
    }

    setBusy(true);
    try {
      await apiRequest('/profile', {
        method: 'PUT',
        body: {
          name: ownerName.trim(),
          email: user?.email,
          mobile: ownerMobile.trim(),
        },
      });
      await refreshUser();
      showAlert('Saved', 'Account name and mobile updated.', 'success');
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const captureFrontId = async (useCamera: boolean) => {
    const perm = useCamera
      ? await ImagePicker.requestCameraPermissionsAsync()
      : await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) {
      showAlert('Permission Needed', 'Camera/Gallery permission is required to select your ID document.', 'warning');
      return;
    }

    const res = useCamera
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.85 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.85 });

    if (!res.canceled && res.assets[0]) {
      const a = res.assets[0];
      setFrontFile({
        uri: a.uri,
        name: a.fileName || `kyc-${Date.now()}.jpg`,
        type: a.mimeType || 'image/jpeg',
      });
      clearError('front_file');
    }
  };

  const submitKyc = async () => {
    const nextErrors: Record<string, string> = {};
    if (!docNumber.trim()) nextErrors.document_number = 'Document number is required.';
    if (!frontFile) nextErrors.front_file = 'Front ID photo is required.';
    if (Object.keys(nextErrors).length > 0) {
      setErrors((prev) => ({ ...prev, ...nextErrors }));
      return;
    }

    setBusy(true);
    try {
      const form = new FormData();
      form.append('document_type', String(docType));
      form.append('document_number', String(docNumber.trim()));
      if (frontFile && frontFile.uri) {
        form.append('front_file', {
          uri: frontFile.uri,
          name: frontFile.name || `kyc-${Date.now()}.jpg`,
          type: frontFile.type || 'image/jpeg',
        } as any);
      }

      await apiRequest('/owner/verification', {
        method: 'POST',
        body: form,
        isMultipart: true,
      });

      showAlert('KYC Submitted', 'Documents uploaded securely for Admin review.', 'success');
      setDocNumber('');
      setFrontFile(null);
      await refreshUser();
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('KYC Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <ScrollView contentContainerStyle={{ paddingBottom: 40 }} keyboardShouldPersistTaps="handled">
        <LinearGradient colors={gradients.heroSplash} style={styles.heroBanner}>
          <View style={styles.avatarRing}>
            {resolveMediaUrl(user?.avatar_path) ? (
              <Image
                source={{ uri: resolveMediaUrl(user?.avatar_path)! }}
                style={{ width: 68, height: 68, borderRadius: 34 }}
              />
            ) : (
              <Text style={styles.avatarText}>{(user?.name || 'O').slice(0, 1).toUpperCase()}</Text>
            )}
          </View>
          <Text style={styles.userName}>{businessName || user?.name}</Text>
          <Text style={styles.userEmail}>{user?.email}</Text>
          <View style={styles.verifiedPill}>
            <Ionicons name="storefront" size={13} color={colors.amber} />
            <Text style={styles.verifiedTxt}>Owner Account</Text>
          </View>
        </LinearGradient>

        <View style={{ padding: 16, gap: 14 }}>
          <GlassCard>
            <Text style={styles.cardHeading}>Profile Picture &amp; Account Details</Text>
            <View style={{ flexDirection: 'row', gap: 8, marginBottom: 14 }}>
              <AuroraButton
                variant="outline"
                title="Photo (Camera)"
                icon="camera-outline"
                loading={busy}
                onPress={() => pickOwnerAvatar(true)}
                style={{ flex: 1 }}
              />
              <AuroraButton
                variant="outline"
                title="Photo (Gallery)"
                icon="image-outline"
                loading={busy}
                onPress={() => pickOwnerAvatar(false)}
                style={{ flex: 1 }}
              />
            </View>
            <GlassInput
              label="Full Name"
              required
              value={ownerName}
              error={errors.name}
              onChangeText={(t) => {
                setOwnerName(t);
                clearError('name');
              }}
            />
            <GlassInput
              label="Mobile Number"
              required
              value={ownerMobile}
              error={errors.mobile}
              onChangeText={(t) => {
                setOwnerMobile(t);
                clearError('mobile');
              }}
            />
            <AuroraButton title="Save Account Info" loading={busy} onPress={saveAccountDetails} />
          </GlassCard>

          <GlassCard>
            <View style={styles.rowBetween}>
              <Text style={styles.cardHeading}>KYC Verification</Text>
              <StatusBadge status={user?.owner_profile?.kyc_status || 'not_submitted'} />
            </View>
            {verifications.map((v) => (
              <Text key={v.id} style={styles.kycItem}>
                • {v.document_type.toUpperCase()} ({v.document_number_masked}) — {v.status}
              </Text>
            ))}

            <View style={styles.docTypeRow}>
              {(['pan', 'aadhaar', 'passport'] as const).map((t) => (
                <TouchableOpacity
                  key={t}
                  onPress={() => setDocType(t)}
                  style={[styles.docPill, docType === t && styles.docPillActive]}
                >
                  <Text style={[styles.docTxt, docType === t && { color: colors.white }]}>
                    {t.toUpperCase()}
                  </Text>
                </TouchableOpacity>
              ))}
            </View>
            <GlassInput
              label="Document Number"
              required
              value={docNumber}
              error={errors.document_number}
              onChangeText={(t) => {
                setDocNumber(t);
                clearError('document_number');
              }}
            />
            <View style={{ flexDirection: 'row', gap: 8, marginBottom: 8 }}>
              <AuroraButton
                variant="outline"
                title="Camera"
                icon="camera-outline"
                onPress={() => captureFrontId(true)}
                style={{ flex: 1 }}
              />
              <AuroraButton
                variant="outline"
                title="Gallery"
                icon="image-outline"
                onPress={() => captureFrontId(false)}
                style={{ flex: 1 }}
              />
            </View>
            {errors.front_file ? (
              <Text style={styles.inlineErr}>{errors.front_file}</Text>
            ) : null}
            {frontFile && <Text style={styles.fileReady}>Attached: {frontFile.name}</Text>}
            <AuroraButton
              title="Upload Verification Doc"
              loading={busy}
              onPress={submitKyc}
              style={{ marginTop: 6 }}
            />
          </GlassCard>

          <GlassCard>
            <Text style={styles.cardHeading}>Business &amp; Bank Payout Details</Text>
            <GlassInput label="Business Name" value={businessName} onChangeText={setBusinessName} />
            <GlassInput label="Address" value={address} onChangeText={setAddress} />
            <GlassInput label="City" value={city} onChangeText={setCity} />
            <GlassInput label="Account Holder Name" value={bankName} onChangeText={setBankName} />
            <GlassInput
              label="Bank Account Number"
              placeholder="Enter to update encrypted account"
              keyboardType="numeric"
              value={bankNumber}
              onChangeText={setBankNumber}
            />
            <GlassInput label="IFSC Code" value={bankIfsc} onChangeText={setBankIfsc} />
            <GlassInput label="UPI ID" value={upiId} onChangeText={setUpiId} />
            <AuroraButton title="Save Payout Details" loading={busy} onPress={saveOwnerProfile} />
          </GlassCard>

          <GlassCard style={{ paddingVertical: 4 }}>
            <MenuRow
              icon="swap-horizontal-outline"
              title="Switch to Buyer Mode"
              subtitle="Browse and rent products across the marketplace"
              onPress={() => switchRole('buyer')}
            />
            <MenuRow
              icon="log-out-outline"
              title="Sign Out"
              danger
              onPress={logout}
              rightElement={<View />}
            />
          </GlassCard>
        </View>
      </ScrollView>
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  heroBanner: {
    paddingTop: 58,
    paddingBottom: 34,
    paddingHorizontal: 20,
    alignItems: 'center',
    borderBottomLeftRadius: 32,
    borderBottomRightRadius: 32,
  },
  avatarRing: {
    width: 74,
    height: 74,
    borderRadius: 37,
    backgroundColor: colors.white,
    borderWidth: 3,
    borderColor: colors.accentYellow,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 10,
  },
  avatarText: { color: colors.violetPrimary, fontSize: 28, fontWeight: '800' },
  userName: { color: colors.white, fontSize: 21, fontWeight: '800' },
  userEmail: { color: colors.violetSoftText, fontSize: 12, marginTop: 2 },
  verifiedPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    backgroundColor: 'rgba(255,255,255,0.16)',
    paddingHorizontal: 12,
    paddingVertical: 5,
    borderRadius: radius.pill,
    marginTop: 10,
  },
  verifiedTxt: { color: colors.white, fontSize: 11, fontWeight: '700' },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  cardHeading: { color: colors.text, fontSize: 16, fontWeight: '800', marginBottom: 10 },
  kycItem: { color: colors.textMuted, fontSize: 12, marginBottom: 6 },
  docTypeRow: { flexDirection: 'row', gap: 8, marginVertical: 10 },
  docPill: {
    flex: 1,
    paddingVertical: 8,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
  },
  docPillActive: { backgroundColor: colors.violetPrimary, borderColor: colors.violetPrimary },
  docTxt: { color: colors.textSecondary, fontSize: 11, fontWeight: '700' },
  fileReady: { color: colors.emerald, fontSize: 12, marginBottom: 6 },
  inlineErr: { color: colors.rose, fontSize: 12, fontWeight: '600', marginBottom: 8 },
});
