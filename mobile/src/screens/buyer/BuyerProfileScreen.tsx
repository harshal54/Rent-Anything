import React, { useEffect, useState } from 'react';
import {
  Alert,
  Image,
  Modal,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage, extractFieldErrors } from '../../api/client';
import { AuroraButton, GlassCard, GlassInput, MenuRow } from '../../components/UI';
import { resolveMediaUrl } from '../../config/env';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { cardShadow, colors, gradients, radius } from '../../theme/tokens';

export const BuyerProfileScreen: React.FC<{ navigation: any }> = ({ navigation }) => {
  const {
    user,
    biometricEnabled,
    toggleBiometric,
    becomeOwner,
    switchRole,
    refreshUser,
    logout,
  } = useAuth();
  const { showAlert } = useAppAlert();

  const [bookingsCount, setBookingsCount] = useState(0);
  const [activeSheet, setActiveSheet] = useState<null | 'edit' | 'address' | 'support' | 'owner'>(null);

  const [name, setName] = useState(user?.name || '');
  const [mobile, setMobile] = useState(user?.mobile || '');
  const [city, setCity] = useState(user?.buyer_profile?.city || '');
  const [businessName, setBusinessName] = useState('');
  const [addrLabel, setAddrLabel] = useState('');
  const [addrLine, setAddrLine] = useState('');
  const [addrCity, setAddrCity] = useState('');
  const [addrPostal, setAddrPostal] = useState('');
  const [ticketSubject, setTicketSubject] = useState('');
  const [ticketMsg, setTicketMsg] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  const clearError = (key: string) =>
    setErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));

  useEffect(() => {
    (async () => {
      try {
        const res = await apiRequest<{ total?: number; data?: any[] }>('/bookings');
        setBookingsCount(res.total ?? (res.data?.length || 0));
      } catch {
        // Ignore offline
      }
    })();
  }, []);

  const saveProfile = async () => {
    const nextErrors: Record<string, string> = {};
    if (!name.trim()) nextErrors.name = 'Full name is required.';
    if (!mobile.trim()) nextErrors.mobile = 'Mobile number is required.';
    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    setErrors({});
    setBusy(true);
    try {
      await apiRequest('/profile', {
        method: 'PUT',
        body: {
          name: name.trim(),
          email: user?.email,
          mobile: mobile.trim(),
          city: city.trim() || undefined,
        },
      });
      await refreshUser();
      setActiveSheet(null);
      showAlert('Saved', 'Your buyer profile has been updated.', 'success');
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const pickAvatar = async (useCamera: boolean) => {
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
      showAlert('Updated', 'Your profile picture has been updated.', 'success');
    } catch (err) {
      showAlert('Upload Failed', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const handleSaveAddress = async () => {
    const nextErrors: Record<string, string> = {};
    if (!addrLabel.trim()) nextErrors.label = 'Address label is required.';
    if (!addrLine.trim()) nextErrors.address = 'Street address is required.';
    if (!addrCity.trim()) nextErrors.addr_city = 'City is required.';
    if (!addrPostal.trim()) nextErrors.postal_code = 'Postal code is required.';
    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    setErrors({});
    setBusy(true);
    try {
      await apiRequest('/addresses', {
        method: 'POST',
        body: {
          label: addrLabel.trim(),
          address: addrLine.trim(),
          city: addrCity.trim(),
          postal_code: addrPostal.trim(),
        },
      });
      setAddrLabel('');
      setAddrLine('');
      setAddrCity('');
      setAddrPostal('');
      await refreshUser();
      setActiveSheet(null);
      showAlert('Address Added', 'Saved to your address book.', 'success');
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const handleSupport = async () => {
    const nextErrors: Record<string, string> = {};
    if (!ticketSubject.trim()) nextErrors.subject = 'Subject is required.';
    if (!ticketMsg.trim()) nextErrors.message = 'Message is required.';
    else if (ticketMsg.trim().length < 5) nextErrors.message = 'Message must be at least 5 characters.';
    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    setErrors({});
    setBusy(true);
    try {
      await apiRequest('/support-tickets', {
        method: 'POST',
        body: {
          subject: ticketSubject.trim(),
          message: ticketMsg.trim(),
          priority: 'medium',
        },
      });
      setTicketSubject('');
      setTicketMsg('');
      setActiveSheet(null);
      showAlert('Ticket Submitted', 'Support team will review your request shortly.', 'success');
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs);
      else showAlert('Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const isOwner = Boolean(user?.roles.includes('owner'));

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <ScrollView contentContainerStyle={{ paddingBottom: 36 }}>
        <LinearGradient colors={gradients.heroSplash} style={styles.heroBanner}>
          <TouchableOpacity onPress={() => setActiveSheet('edit')} style={styles.avatarRing}>
            {resolveMediaUrl(user?.avatar_path) ? (
              <Image
                source={{ uri: resolveMediaUrl(user?.avatar_path)! }}
                style={{ width: 70, height: 70, borderRadius: 35 }}
              />
            ) : (
              <Text style={styles.avatarText}>{(user?.name || 'U').slice(0, 1).toUpperCase()}</Text>
            )}
          </TouchableOpacity>
          <Text style={styles.userName}>{user?.name}</Text>
          <Text style={styles.userEmail}>{user?.email}</Text>
          <View style={styles.verifiedPill}>
            <Ionicons name="shield-checkmark" size={13} color={colors.amber} />
            <Text style={styles.verifiedTxt}>Verified Renter</Text>
          </View>
        </LinearGradient>

        {/* Floating 3-Column Stats Card */}
        <View style={styles.statsWrap}>
          <GlassCard style={styles.statsCard}>
            <View style={styles.statCol}>
              <Text style={styles.statVal}>{bookingsCount}</Text>
              <Text style={styles.statLbl}>Bookings</Text>
            </View>
            <View style={styles.statDivider} />
            <View style={styles.statCol}>
              <Text style={styles.statVal}>{user?.buyer_profile?.saved_addresses_json?.length || 0}</Text>
              <Text style={styles.statLbl}>Addresses</Text>
            </View>
            <View style={styles.statDivider} />
            <View style={styles.statCol}>
              <Text style={styles.statVal}>{isOwner ? 'Owner' : 'Buyer'}</Text>
              <Text style={styles.statLbl}>Mode</Text>
            </View>
          </GlassCard>
        </View>

        <View style={{ paddingHorizontal: 16, gap: 14, marginTop: 14 }}>
          <GlassCard style={{ paddingVertical: 4 }}>
            <MenuRow
              icon="receipt-outline"
              title="My Bookings"
              subtitle="Track active rentals & pay invoices"
              onPress={() => navigation.navigate('BookingsTab')}
            />
            <MenuRow
              icon="notifications-outline"
              title="Notifications"
              subtitle="Reminders & Razorpay receipts"
              onPress={() => navigation.navigate('AlertsTab')}
            />
            <MenuRow
              icon="person-outline"
              title="Edit Profile"
              subtitle={`${user?.mobile} • ${user?.buyer_profile?.city || 'Set city'}`}
              onPress={() => setActiveSheet('edit')}
            />
            <MenuRow
              icon="location-outline"
              title="Saved Addresses"
              subtitle={`${user?.buyer_profile?.saved_addresses_json?.length || 0} saved delivery locations`}
              onPress={() => setActiveSheet('address')}
            />
            <MenuRow
              icon="storefront-outline"
              title={isOwner ? 'Switch to Owner Mode' : 'Become an Owner'}
              subtitle={isOwner ? 'Manage your rental listings & payouts' : 'List products & earn on this account'}
              onPress={() => (isOwner ? switchRole('owner') : setActiveSheet('owner'))}
            />
            <MenuRow
              icon="finger-print-outline"
              title="Biometric App Lock"
              subtitle="Protect mobile wallet & bookings"
              rightElement={
                <Switch
                  value={biometricEnabled}
                  onValueChange={async (val) => {
                    const ok = await toggleBiometric(val);
                    if (!ok && val) {
                      showAlert('Unavailable', 'No biometric hardware found on device.', 'warning');
                    }
                  }}
                  trackColor={{ false: '#CBD5E1', true: colors.violetBright }}
                />
              }
            />
            <MenuRow
              icon="help-circle-outline"
              title="Help & Support"
              subtitle="Open a concierge support ticket"
              onPress={() => setActiveSheet('support')}
            />
            <MenuRow
              icon="log-out-outline"
              title="Log Out"
              danger
              onPress={logout}
              rightElement={<View />}
            />
          </GlassCard>
        </View>
      </ScrollView>

      <Modal visible={Boolean(activeSheet)} animationType="slide" transparent>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalSheet}>
            <View style={styles.modalHeader}>
              <Text style={styles.modalTitle}>
                {activeSheet === 'edit'
                  ? 'Edit Profile'
                  : activeSheet === 'address'
                    ? 'Saved Addresses'
                    : activeSheet === 'owner'
                      ? 'Become an Owner'
                      : 'Support Concierge'}
              </Text>
              <TouchableOpacity onPress={() => setActiveSheet(null)}>
                <Ionicons name="close" size={24} color={colors.text} />
              </TouchableOpacity>
            </View>

            <ScrollView>
              {activeSheet === 'edit' && (
                <>
                  <View style={{ alignItems: 'center', marginBottom: 14 }}>
                    <View style={[styles.avatarRing, { borderColor: colors.violetBright, backgroundColor: colors.lavenderTint }]}>
                      {resolveMediaUrl(user?.avatar_path) ? (
                        <Image
                          source={{ uri: resolveMediaUrl(user?.avatar_path)! }}
                          style={{ width: 70, height: 70, borderRadius: 35 }}
                        />
                      ) : (
                        <Text style={styles.avatarText}>{(user?.name || 'U').slice(0, 1).toUpperCase()}</Text>
                      )}
                    </View>
                    <View style={{ flexDirection: 'row', gap: 10, width: '100%' }}>
                      <AuroraButton
                        variant="outline"
                        title="Camera"
                        icon="camera-outline"
                        loading={busy}
                        onPress={() => pickAvatar(true)}
                        style={{ flex: 1 }}
                      />
                      <AuroraButton
                        variant="outline"
                        title="Gallery"
                        icon="image-outline"
                        loading={busy}
                        onPress={() => pickAvatar(false)}
                        style={{ flex: 1 }}
                      />
                    </View>
                  </View>
                  <GlassInput
                    label="Full Name"
                    required
                    value={name}
                    error={errors.name}
                    onChangeText={(t) => {
                      setName(t);
                      clearError('name');
                    }}
                  />
                  <GlassInput
                    label="Mobile Number"
                    required
                    value={mobile}
                    error={errors.mobile}
                    onChangeText={(t) => {
                      setMobile(t);
                      clearError('mobile');
                    }}
                  />
                  <GlassInput label="City" value={city} error={errors.city} onChangeText={setCity} />
                  <AuroraButton title="Save Profile" loading={busy} onPress={saveProfile} />
                </>
              )}

              {activeSheet === 'address' && (
                <>
                  {user?.buyer_profile?.saved_addresses_json?.map((a, idx) => (
                    <Text key={idx} style={styles.savedAddr}>
                      • {a.label}: {a.address}, {a.city} ({a.postal_code})
                    </Text>
                  ))}
                  <GlassInput
                    label="Label (Home / Office)"
                    required
                    value={addrLabel}
                    error={errors.label}
                    onChangeText={(t) => {
                      setAddrLabel(t);
                      clearError('label');
                    }}
                  />
                  <GlassInput
                    label="Street Address"
                    required
                    value={addrLine}
                    error={errors.address}
                    onChangeText={(t) => {
                      setAddrLine(t);
                      clearError('address');
                    }}
                  />
                  <GlassInput
                    label="City"
                    required
                    value={addrCity}
                    error={errors.addr_city}
                    onChangeText={(t) => {
                      setAddrCity(t);
                      clearError('addr_city');
                    }}
                  />
                  <GlassInput
                    label="Postal Code"
                    required
                    value={addrPostal}
                    error={errors.postal_code}
                    onChangeText={(t) => {
                      setAddrPostal(t);
                      clearError('postal_code');
                    }}
                  />
                  <AuroraButton title="Add Address" loading={busy} onPress={handleSaveAddress} />
                </>
              )}

              {activeSheet === 'owner' && (
                <>
                  <Text style={styles.ownerHint}>
                    Unlock Owner Mode on your existing account without creating a second login.
                  </Text>
                  <GlassInput
                    label="Business / Studio Name (Optional)"
                    placeholder="e.g., Pixel Gear Rentals"
                    value={businessName}
                    onChangeText={setBusinessName}
                  />
                  <AuroraButton
                    title="Activate Owner Workspace"
                    onPress={async () => {
                      await becomeOwner(businessName);
                      setActiveSheet(null);
                    }}
                  />
                </>
              )}

              {activeSheet === 'support' && (
                <>
                  <GlassInput
                    label="Subject"
                    required
                    value={ticketSubject}
                    error={errors.subject}
                    onChangeText={(t) => {
                      setTicketSubject(t);
                      clearError('subject');
                    }}
                  />
                  <GlassInput
                    label="Message"
                    required
                    value={ticketMsg}
                    error={errors.message}
                    onChangeText={(t) => {
                      setTicketMsg(t);
                      clearError('message');
                    }}
                    multiline
                  />
                  <AuroraButton title="Submit Ticket" loading={busy} onPress={handleSupport} />
                </>
              )}
            </ScrollView>
          </View>
        </View>
      </Modal>
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  heroBanner: {
    paddingTop: 58,
    paddingBottom: 56,
    paddingHorizontal: 20,
    alignItems: 'center',
    borderBottomLeftRadius: 32,
    borderBottomRightRadius: 32,
  },
  avatarRing: {
    width: 76,
    height: 76,
    borderRadius: 38,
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
  statsWrap: { paddingHorizontal: 16, marginTop: -32 },
  statsCard: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 14,
    paddingHorizontal: 8,
  },
  statCol: { flex: 1, alignItems: 'center' },
  statVal: { color: colors.text, fontSize: 18, fontWeight: '800' },
  statLbl: { color: colors.textMuted, fontSize: 11, marginTop: 2 },
  statDivider: { width: 1, height: 28, backgroundColor: colors.border },
  modalBackdrop: {
    flex: 1,
    backgroundColor: 'rgba(17, 24, 39, 0.55)',
    justifyContent: 'flex-end',
  },
  modalSheet: {
    maxHeight: '80%',
    backgroundColor: colors.white,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    padding: 20,
    ...cardShadow,
  },
  modalHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 14,
  },
  modalTitle: { color: colors.text, fontSize: 18, fontWeight: '800' },
  savedAddr: { color: colors.textSecondary, fontSize: 13, marginBottom: 8 },
  ownerHint: { color: colors.textMuted, fontSize: 13, marginBottom: 14, lineHeight: 19 },
});
