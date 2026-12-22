import React, { useCallback, useEffect, useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage } from '../../api/client';
import { AuroraButton, GlassCard, StatusBadge } from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { colors, gradients, radius } from '../../theme/tokens';
import { Booking, OwnerProfile, OwnerWallet } from '../../types/models';
import { launchRazorpayCheckout } from '../../utils/checkout';

export const OwnerDashboardScreen: React.FC<{ navigation: any }> = ({ navigation }) => {
  const { user, refreshUser, switchRole } = useAuth();
  const { showAlert } = useAppAlert();
  const [profile, setProfile] = useState<OwnerProfile | null>(null);
  const [regFee, setRegFee] = useState<number>(999);
  const [wallet, setWallet] = useState<OwnerWallet | null>(null);
  const [bookingsCount, setBookingsCount] = useState(0);
  const [refreshing, setRefreshing] = useState(false);
  const [payingFee, setPayingFee] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const [onbRes, earnRes, bkgRes] = await Promise.all([
        apiRequest<{ profile: OwnerProfile; registration_fee: number }>('/owner/onboarding'),
        apiRequest<{ wallet: OwnerWallet }>('/owner/earnings'),
        apiRequest<{ data: Booking[]; total?: number }>('/owner/bookings'),
      ]);
      setProfile(onbRes.profile);
      setRegFee(onbRes.registration_fee || 999);
      setWallet(earnRes.wallet);
      setBookingsCount(bkgRes.total ?? (bkgRes.data?.length || 0));
    } catch (err) {
      showAlert('Dashboard Error', extractErrorMessage(err), 'error');
    } finally {
      setRefreshing(false);
    }
  }, [showAlert]);

  useEffect(() => {
    load();
  }, [load]);

  const payOnboardingFee = async () => {
    setPayingFee(true);
    try {
      const orderRes = await apiRequest<{ order_id: string; checkout_url: string }>(
        '/payments/owner-onboarding/order',
        {
          method: 'POST',
          body: { idempotency_key: `rn-onb-${user?.id}-${Date.now()}` },
        }
      );
      const res = await launchRazorpayCheckout(orderRes.checkout_url, orderRes.order_id);
      await refreshUser();
      await load();
      showAlert(
        'Onboarding Fee',
        res.paid ? 'Fee paid! Listing privileges unlock once KYC is approved.' : `Status: ${res.status}`,
        res.paid ? 'success' : 'info'
      );
    } catch (err) {
      showAlert('Payment Error', extractErrorMessage(err), 'error');
    } finally {
      setPayingFee(false);
    }
  };

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <ScrollView
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={load} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ paddingBottom: 38 }}
      >
        <LinearGradient colors={gradients.headerPurple} style={styles.headerBanner}>
          <View style={styles.rowBetween}>
            <View>
              <Text style={styles.mono}>OWNER STUDIO</Text>
              <Text style={styles.title}>{profile?.business_name || user?.name}</Text>
            </View>
            <TouchableOpacity onPress={() => switchRole('buyer')} style={styles.modeChip}>
              <Ionicons name="swap-horizontal" size={14} color={colors.white} />
              <Text style={styles.modeChipTxt}>Buyer Mode</Text>
            </TouchableOpacity>
          </View>
        </LinearGradient>

        <View style={styles.floatingStatsWrap}>
          <GlassCard style={styles.statsCard}>
            <View style={styles.statCol}>
              <Text style={[styles.statVal, { color: colors.emerald }]}>
                ₹{Number(wallet?.available_balance || 0).toFixed(0)}
              </Text>
              <Text style={styles.statLbl}>Available</Text>
            </View>
            <View style={styles.statDivider} />
            <View style={styles.statCol}>
              <Text style={[styles.statVal, { color: colors.amber }]}>
                ₹{Number(wallet?.pending_balance || 0).toFixed(0)}
              </Text>
              <Text style={styles.statLbl}>Pending</Text>
            </View>
            <View style={styles.statDivider} />
            <View style={styles.statCol}>
              <Text style={styles.statVal}>{bookingsCount}</Text>
              <Text style={styles.statLbl}>Bookings</Text>
            </View>
          </GlassCard>
        </View>

        <View style={{ padding: 16, gap: 14 }}>
          <GlassCard>
            <View style={styles.rowBetween}>
              <Text style={styles.cardHeading}>Onboarding Readiness</Text>
              <StatusBadge status={profile?.can_list_products ? 'approved' : 'pending'} />
            </View>

            <View style={styles.statusRow}>
              <Text style={styles.label}>Identity KYC</Text>
              <StatusBadge status={profile?.kyc_status || 'not_submitted'} />
            </View>
            <View style={styles.statusRow}>
              <Text style={styles.label}>Registration Fee (₹{regFee})</Text>
              <StatusBadge status={profile?.onboarding_fee_paid ? 'paid' : 'pending'} />
            </View>

            {profile?.kyc_status !== 'approved' && (
              <AuroraButton
                variant="outline"
                title="Upload KYC Verification Docs"
                onPress={() => navigation.navigate('OwnerProfileTab')}
                style={{ marginTop: 12 }}
              />
            )}

            {!profile?.onboarding_fee_paid && (
              <AuroraButton
                title={`Pay ₹${regFee} Registration Fee`}
                icon="card-outline"
                loading={payingFee}
                onPress={payOnboardingFee}
                style={{ marginTop: 10 }}
              />
            )}
          </GlassCard>

          <GlassCard>
            <Text style={styles.cardHeading}>Lifetime Earnings</Text>
            <Text style={styles.bigEarned}>₹{Number(wallet?.total_earned || 0).toFixed(2)}</Text>
            <Text style={styles.earnedSub}>
              Withdrawn to bank/UPI: ₹{Number(wallet?.withdrawn_balance || 0).toFixed(2)}
            </Text>
          </GlassCard>

          <AuroraButton
            title="Manage Rental Inventory →"
            icon="cube-outline"
            onPress={() => navigation.navigate('OwnerProductsTab')}
          />
        </View>
      </ScrollView>
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  headerBanner: {
    paddingTop: 54,
    paddingBottom: 52,
    paddingHorizontal: 18,
    borderBottomLeftRadius: 28,
    borderBottomRightRadius: 28,
  },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  mono: { color: colors.violetSoftText, fontSize: 10, fontWeight: '700', letterSpacing: 1.5 },
  title: { color: colors.white, fontSize: 22, fontWeight: '800', marginTop: 4 },
  modeChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    backgroundColor: 'rgba(255,255,255,0.18)',
    paddingHorizontal: 12,
    paddingVertical: 7,
    borderRadius: radius.pill,
  },
  modeChipTxt: { color: colors.white, fontSize: 12, fontWeight: '700' },
  floatingStatsWrap: { paddingHorizontal: 16, marginTop: -30 },
  statsCard: { flexDirection: 'row', alignItems: 'center', paddingVertical: 14, paddingHorizontal: 8 },
  statCol: { flex: 1, alignItems: 'center' },
  statVal: { color: colors.text, fontSize: 18, fontWeight: '800' },
  statLbl: { color: colors.textMuted, fontSize: 11, marginTop: 2 },
  statDivider: { width: 1, height: 28, backgroundColor: colors.border },
  cardHeading: { color: colors.text, fontSize: 16, fontWeight: '800' },
  statusRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginTop: 12,
  },
  label: { color: colors.textSecondary, fontSize: 13 },
  bigEarned: { color: colors.violetPrimary, fontSize: 28, fontWeight: '800', marginTop: 6 },
  earnedSub: { color: colors.textMuted, fontSize: 12, marginTop: 3 },
});
