import React, { useCallback, useEffect, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage, extractFieldErrors } from '../../api/client';
import {
  AuroraButton,
  GlassCard,
  GlassInput,
  StatusBadge,
} from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { colors, gradients, radius } from '../../theme/tokens';
import {
  OwnerPayout,
  OwnerPayoutConfig,
  OwnerWallet,
  OwnerWalletTransaction,
} from '../../types/models';

export const OwnerEarningsScreen: React.FC<{ navigation: any }> = ({ navigation }) => {
  const { showAlert } = useAppAlert();
  const [wallet, setWallet] = useState<OwnerWallet | null>(null);
  const [transactions, setTransactions] = useState<OwnerWalletTransaction[]>([]);
  const [payouts, setPayouts] = useState<OwnerPayout[]>([]);
  const [payoutConfig, setPayoutConfig] = useState<OwnerPayoutConfig | null>(null);
  const [amount, setAmount] = useState('');
  const [amountError, setAmountError] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [requesting, setRequesting] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const res = await apiRequest<{
        wallet: OwnerWallet;
        transactions: OwnerWalletTransaction[];
        payouts: OwnerPayout[];
        payout_config?: OwnerPayoutConfig;
      }>('/owner/earnings');
      setWallet(res.wallet);
      setTransactions(res.transactions || []);
      setPayouts(res.payouts || []);
      setPayoutConfig(res.payout_config || null);
    } catch (err) {
      showAlert('Load Error', extractErrorMessage(err), 'error');
    } finally {
      setRefreshing(false);
    }
  }, [showAlert]);

  useEffect(() => {
    load();
  }, [load]);

  const availableBalance = Number(wallet?.available_balance || 0);

  const setPercentageAmount = (pct: number) => {
    const val = Math.floor(availableBalance * pct * 100) / 100;
    if (val > 0) {
      setAmount(String(val));
      setAmountError('');
    }
  };

  const requestPayout = async () => {
    const val = Number(amount);
    const minAmt = payoutConfig?.min_payout_amount || 10;
    if (!amount.trim()) {
      setAmountError('Withdrawal amount is required.');
      return;
    }
    if (!val || val < minAmt) {
      setAmountError(`Minimum withdrawal amount is ₹${minAmt}.`);
      return;
    }
    if (val > availableBalance) {
      setAmountError(`Exceeds available balance (₹${availableBalance.toFixed(2)}).`);
      return;
    }
    if (!payoutConfig?.has_bank_or_upi) {
      showAlert(
        'Bank / UPI Required',
        'Please save your Bank Account or UPI ID in Owner Profile before withdrawing.',
        'warning',
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Go to Profile', onPress: () => navigation.navigate('OwnerProfileTab') },
        ]
      );
      return;
    }
    setAmountError('');
    setRequesting(true);
    try {
      const res = await apiRequest<{ message: string; payout: OwnerPayout }>('/owner/payouts', {
        method: 'POST',
        body: { amount: val },
      });
      setAmount('');
      showAlert('Withdrawal Submitted', res.message || 'Payout request recorded.', 'success');
      await load();
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (fieldErrs.amount) setAmountError(fieldErrs.amount);
      else showAlert('Payout Error', extractErrorMessage(err), 'error');
    } finally {
      setRequesting(false);
    }
  };

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <ScrollView
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={load} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ paddingBottom: 40 }}
      >
        <LinearGradient colors={gradients.headerPurple} style={styles.headerBanner}>
          <Text style={styles.mono}>OWNER WALLET & RAZORPAYX PAYOUTS</Text>
          <Text style={styles.title}>₹{availableBalance.toFixed(2)}</Text>
          <Text style={styles.bannerSub}>Available Balance Ready for Bank Transfer</Text>
        </LinearGradient>

        <View style={{ padding: 16, gap: 14 }}>
          <View style={styles.kpiRow}>
            <GlassCard style={styles.kpiBox}>
              <Text style={styles.kpiLabel}>Pending Escrow</Text>
              <Text style={[styles.kpiVal, { color: colors.amber }]}>
                ₹{Number(wallet?.pending_balance || 0).toFixed(2)}
              </Text>
            </GlassCard>
            <GlassCard style={styles.kpiBox}>
              <Text style={styles.kpiLabel}>Admin Fee Deducted</Text>
              <Text style={[styles.kpiVal, { color: colors.coral }]}>
                ₹{Number(wallet?.total_commission_deducted || 0).toFixed(2)}
              </Text>
            </GlassCard>
          </View>

          <View style={styles.kpiRow}>
            <GlassCard style={styles.kpiBox}>
              <Text style={styles.kpiLabel}>Lifetime Net</Text>
              <Text style={[styles.kpiVal, { color: colors.violetPrimary }]}>
                ₹{Number(wallet?.total_earned || 0).toFixed(2)}
              </Text>
            </GlassCard>
            <GlassCard style={styles.kpiBox}>
              <Text style={styles.kpiLabel}>Withdrawn to Bank</Text>
              <Text style={[styles.kpiVal, { color: colors.emerald }]}>
                ₹{Number(wallet?.withdrawn_balance || 0).toFixed(2)}
              </Text>
            </GlassCard>
          </View>

          <GlassCard>
            <View style={styles.cardHeaderRow}>
              <Text style={styles.cardHeading}>Withdraw to Bank / UPI</Text>
              {payoutConfig?.razorpayx_enabled ? (
                <StatusBadge status={payoutConfig.auto_payout_enabled ? 'instant razorpayx' : 'razorpayx'} />
              ) : (
                <StatusBadge status="admin payout" />
              )}
            </View>

            {payoutConfig?.has_bank_or_upi ? (
              <View style={styles.destPill}>
                <Ionicons name="business-outline" size={16} color={colors.violetPrimary} />
                <Text style={styles.destTxt}>
                  Destination: {payoutConfig.destination_summary}
                </Text>
                <TouchableOpacity onPress={() => navigation.navigate('OwnerProfileTab')}>
                  <Text style={styles.changeTxt}>Change</Text>
                </TouchableOpacity>
              </View>
            ) : (
              <TouchableOpacity
                onPress={() => navigation.navigate('OwnerProfileTab')}
                style={styles.warnPill}
              >
                <Ionicons name="alert-circle-outline" size={16} color={colors.violetDark} />
                <Text style={styles.warnTxt}>
                  Add Bank Account or UPI ID in Profile to withdraw →
                </Text>
              </TouchableOpacity>
            )}

            <View style={styles.quickRow}>
              {[
                { label: '25%', pct: 0.25 },
                { label: '50%', pct: 0.5 },
                { label: 'Max', pct: 1 },
              ].map((q) => (
                <TouchableOpacity
                  key={q.label}
                  onPress={() => setPercentageAmount(q.pct)}
                  style={styles.quickChip}
                >
                  <Text style={styles.quickChipTxt}>{q.label}</Text>
                </TouchableOpacity>
              ))}
            </View>

            <GlassInput
              label={`Withdrawal Amount (Min ₹${payoutConfig?.min_payout_amount ?? 10})`}
              required
              keyboardType="numeric"
              placeholder="e.g., 450"
              value={amount}
              error={amountError}
              onChangeText={(t) => {
                setAmount(t);
                if (amountError) setAmountError('');
              }}
            />
            <AuroraButton
              title={
                payoutConfig?.auto_payout_enabled && payoutConfig?.razorpayx_enabled
                  ? 'Credit to Bank Now (RazorpayX)'
                  : 'Request Bank Payout'
              }
              icon="cash-outline"
              loading={requesting}
              onPress={requestPayout}
            />
          </GlassCard>

          <GlassCard>
            <Text style={styles.cardHeading}>Payout History</Text>
            {payouts.length === 0 ? (
              <Text style={styles.emptyTxt}>No payout requests yet.</Text>
            ) : (
              payouts.map((p) => (
                <View key={p.id} style={styles.listRow}>
                  <View style={{ flex: 1, paddingRight: 10 }}>
                    <Text style={styles.listTitle}>{p.payout_reference}</Text>
                    <Text style={styles.listSub}>
                      {new Date(p.created_at).toLocaleDateString()} •{' '}
                      {(p.payout_mode || 'manual').toUpperCase()}
                      {p.razorpay_payout_id ? ` • ${p.razorpay_payout_id}` : ''}
                    </Text>
                    {(p.failure_reason || p.rejection_reason) ? (
                      <Text style={styles.errNote}>
                        {p.failure_reason || p.rejection_reason}
                      </Text>
                    ) : null}
                  </View>
                  <View style={{ alignItems: 'flex-end', gap: 4 }}>
                    <Text style={styles.amountTxt}>₹{Number(p.amount).toFixed(2)}</Text>
                    <StatusBadge status={p.status} />
                  </View>
                </View>
              ))
            )}
          </GlassCard>

          <GlassCard>
            <Text style={styles.cardHeading}>Wallet Credit &amp; Debit Ledger</Text>
            {transactions.length === 0 ? (
              <Text style={styles.emptyTxt}>No wallet entries yet.</Text>
            ) : (
              transactions.map((t) => {
                const rawAmount = Number(t.amount);
                const isCredit = t.direction ? t.direction === 'credit' : rawAmount >= 0;
                const absAmt = Math.abs(rawAmount).toFixed(2);
                return (
                  <View key={t.id} style={styles.listRow}>
                    <View style={{ flex: 1, paddingRight: 10 }}>
                      <Text style={styles.listTitle}>{t.description}</Text>
                      <Text style={styles.listSub}>
                        {t.type.replace(/_/g, ' ').toUpperCase()}
                        {t.balance_after !== undefined
                          ? ` • Bal ₹${Number(t.balance_after).toFixed(2)}`
                          : ''}
                      </Text>
                    </View>
                    <Text
                      style={[
                        styles.amountTxt,
                        { color: isCredit ? colors.emerald : colors.rose },
                      ]}
                    >
                      {isCredit ? '+' : '-'}₹{absAmt}
                    </Text>
                  </View>
                );
              })
            )}
          </GlassCard>
        </View>
      </ScrollView>
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  headerBanner: {
    paddingTop: 54,
    paddingBottom: 24,
    paddingHorizontal: 18,
    borderBottomLeftRadius: 28,
    borderBottomRightRadius: 28,
  },
  mono: { color: colors.violetSoftText, fontSize: 10, fontWeight: '700', letterSpacing: 1.5 },
  title: { color: colors.white, fontSize: 32, fontWeight: '800', marginTop: 4 },
  bannerSub: { color: colors.violetSoftText, fontSize: 12, marginTop: 2 },
  kpiRow: { flexDirection: 'row', gap: 10 },
  kpiBox: { flex: 1 },
  kpiLabel: { color: colors.textMuted, fontSize: 11, fontWeight: '600' },
  kpiVal: { color: colors.text, fontSize: 18, fontWeight: '800', marginTop: 4 },
  cardHeaderRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 10,
  },
  cardHeading: { color: colors.text, fontSize: 16, fontWeight: '800' },
  destPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: colors.lavenderTint,
    paddingHorizontal: 12,
    paddingVertical: 9,
    borderRadius: 12,
    marginBottom: 12,
  },
  destTxt: { color: colors.violetPrimary, fontSize: 12, fontWeight: '700', flex: 1 },
  changeTxt: { color: colors.violetBright, fontSize: 12, fontWeight: '800' },
  warnPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: colors.yellowSoft,
    paddingHorizontal: 12,
    paddingVertical: 9,
    borderRadius: 12,
    marginBottom: 12,
  },
  warnTxt: { color: colors.violetDark, fontSize: 12, fontWeight: '700', flex: 1 },
  quickRow: { flexDirection: 'row', gap: 8, marginBottom: 12 },
  quickChip: {
    flex: 1,
    paddingVertical: 7,
    borderRadius: radius.pill,
    backgroundColor: colors.surfaceMuted,
    borderWidth: 1,
    borderColor: colors.border,
    alignItems: 'center',
  },
  quickChipTxt: { color: colors.violetPrimary, fontSize: 12, fontWeight: '800' },
  emptyTxt: { color: colors.textMuted, fontSize: 13, marginTop: 8 },
  listRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 10,
    borderTopWidth: 1,
    borderTopColor: colors.border,
  },
  listTitle: { color: colors.text, fontSize: 13, fontWeight: '700' },
  listSub: { color: colors.textDim, fontSize: 11, marginTop: 2 },
  errNote: { color: colors.rose, fontSize: 11, marginTop: 2 },
  amountTxt: { color: colors.text, fontSize: 14, fontWeight: '800' },
});
