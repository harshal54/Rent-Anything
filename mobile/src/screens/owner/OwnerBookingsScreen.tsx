import React, { useCallback, useEffect, useState } from 'react';
import { FlatList, Modal, RefreshControl, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage, extractFieldErrors } from '../../api/client';
import {
  AuroraButton,
  EmptyState,
  GlassCard,
  GlassInput,
  StatusBadge,
} from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { cardShadow, colors, gradients, radius } from '../../theme/tokens';
import { Booking } from '../../types/models';

export const OwnerBookingsScreen: React.FC = () => {
  const { showAlert } = useAppAlert();
  const [bookings, setBookings] = useState<Booking[]>([]);
  const [refreshing, setRefreshing] = useState(false);
  const [returnTarget, setReturnTarget] = useState<Booking | null>(null);
  const [condition, setCondition] = useState<'good' | 'damaged' | 'missing'>('good');
  const [damageNotes, setDamageNotes] = useState('');
  const [damageCharge, setDamageCharge] = useState('0');
  const [returnErrors, setReturnErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const res = await apiRequest<{ data: Booking[] }>('/owner/bookings');
      setBookings(res.data || []);
    } catch (err) {
      showAlert('Load Error', extractErrorMessage(err), 'error');
    } finally {
      setRefreshing(false);
    }
  }, [showAlert]);

  useEffect(() => {
    load();
  }, [load]);

  const act = async (id: number, action: 'accept' | 'reject' | 'ready' | 'handover', body?: any) => {
    setBusy(true);
    try {
      await apiRequest(`/owner/bookings/${id}/${action}`, { method: 'POST', body });
      await load();
    } catch (err) {
      showAlert('Action Failed', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const submitReturn = async () => {
    if (!returnTarget) return;
    if (condition !== 'good' && !damageNotes.trim()) {
      setReturnErrors({ damage_notes: 'Please describe the damage or missing item.' });
      return;
    }
    setReturnErrors({});
    setBusy(true);
    try {
      await apiRequest(`/owner/bookings/${returnTarget.id}/return`, {
        method: 'POST',
        body: {
          condition_status: condition,
          damage_notes: damageNotes.trim() || undefined,
          additional_damage_charge: Number(damageCharge || 0),
        },
      });
      setReturnTarget(null);
      setDamageNotes('');
      setDamageCharge('0');
      showAlert('Return Recorded', 'Booking inspection submitted successfully.', 'success');
      await load();
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) setReturnErrors(fieldErrs);
      else showAlert('Return Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <LinearGradient colors={gradients.headerPurple} style={styles.headerBanner}>
        <Text style={styles.mono}>INCOMING ORDERS</Text>
        <Text style={styles.title}>Owner Bookings</Text>
      </LinearGradient>

      <FlatList
        data={bookings}
        keyExtractor={(item) => String(item.id)}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={load} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 32 }}
        ListEmptyComponent={
          <EmptyState
            icon="calendar-clear-outline"
            title="No Rental Requests"
            subtitle="Requests from buyers will appear here for approval and handover."
          />
        }
        renderItem={({ item }) => (
          <GlassCard>
            <View style={styles.rowBetween}>
              <Text style={styles.refText}>{item.booking_reference}</Text>
              <StatusBadge status={item.status} />
            </View>
            <Text style={styles.prodTitle}>{item.product?.title}</Text>
            <Text style={styles.meta}>
              Buyer: {item.buyer?.name} ({item.buyer?.mobile || 'N/A'})
            </Text>
            <Text style={styles.meta}>
              {new Date(item.start_at).toLocaleDateString()} → {new Date(item.end_at).toLocaleDateString()} •{' '}
              <Text style={styles.priceHighlight}>₹{item.total_payable}</Text>
            </Text>

            <View style={styles.actionsRow}>
              {item.status === 'pending_owner_approval' && (
                <>
                  <AuroraButton
                    title="Accept"
                    loading={busy}
                    onPress={() => act(item.id, 'accept')}
                    style={{ flex: 1 }}
                  />
                  <AuroraButton
                    variant="danger"
                    title="Reject"
                    loading={busy}
                    onPress={() =>
                      act(item.id, 'reject', { reason: 'Schedule conflict with item availability' })
                    }
                    style={{ flex: 1 }}
                  />
                </>
              )}
              {item.status === 'confirmed' && (
                <AuroraButton
                  variant="outline"
                  title="Mark Ready"
                  loading={busy}
                  onPress={() => act(item.id, 'ready')}
                  style={{ flex: 1 }}
                />
              )}
              {['confirmed', 'ready_for_pickup'].includes(item.status) && (
                <AuroraButton
                  title="Confirm Handover"
                  loading={busy}
                  onPress={() => act(item.id, 'handover')}
                  style={{ flex: 1 }}
                />
              )}
              {['rented_out', 'return_pending', 'overdue'].includes(item.status) && (
                <AuroraButton
                  title="Inspect & Confirm Return"
                  onPress={() => setReturnTarget(item)}
                  style={{ flex: 1 }}
                />
              )}
            </View>
          </GlassCard>
        )}
      />

      <Modal visible={Boolean(returnTarget)} animationType="slide" transparent>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <View style={styles.rowBetween}>
              <Text style={styles.modalTitle}>Return Inspection</Text>
              <TouchableOpacity onPress={() => setReturnTarget(null)}>
                <Ionicons name="close" size={24} color={colors.text} />
              </TouchableOpacity>
            </View>
            <View style={styles.condRow}>
              {(['good', 'damaged', 'missing'] as const).map((c) => (
                <TouchableOpacity
                  key={c}
                  onPress={() => setCondition(c)}
                  style={[styles.condPill, condition === c && styles.condPillActive]}
                >
                  <Text style={[styles.condTxt, condition === c && { color: colors.white }]}>
                    {c.toUpperCase()}
                  </Text>
                </TouchableOpacity>
              ))}
            </View>
            {condition !== 'good' && (
              <>
                <GlassInput
                  label="Damage / Missing Notes"
                  required
                  value={damageNotes}
                  error={returnErrors.damage_notes}
                  onChangeText={(t) => {
                    setDamageNotes(t);
                    setReturnErrors((prev) => ({ ...prev, damage_notes: '' }));
                  }}
                  multiline
                />
                <GlassInput
                  label="Additional Damage Charge (₹)"
                  keyboardType="numeric"
                  value={damageCharge}
                  error={returnErrors.additional_damage_charge}
                  onChangeText={setDamageCharge}
                />
              </>
            )}
            <AuroraButton title="Submit Return Inspection" loading={busy} onPress={submitReturn} />
          </View>
        </View>
      </Modal>
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  headerBanner: {
    paddingTop: 54,
    paddingBottom: 22,
    paddingHorizontal: 18,
    borderBottomLeftRadius: 26,
    borderBottomRightRadius: 26,
  },
  mono: { color: colors.violetSoftText, fontSize: 10, fontWeight: '700', letterSpacing: 1.5 },
  title: { color: colors.white, fontSize: 24, fontWeight: '800', marginTop: 4 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  refText: { color: colors.violetPrimary, fontSize: 12, fontWeight: '800' },
  prodTitle: { color: colors.text, fontSize: 16, fontWeight: '800', marginTop: 4 },
  meta: { color: colors.textMuted, fontSize: 12, marginTop: 3 },
  priceHighlight: { color: colors.text, fontWeight: '800' },
  actionsRow: { flexDirection: 'row', gap: 8, marginTop: 12 },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(17, 24, 39, 0.55)', justifyContent: 'flex-end' },
  modalCard: {
    backgroundColor: colors.white,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    padding: 20,
    ...cardShadow,
  },
  modalTitle: { color: colors.text, fontSize: 18, fontWeight: '800', marginBottom: 12 },
  condRow: { flexDirection: 'row', gap: 8, marginBottom: 14 },
  condPill: {
    flex: 1,
    paddingVertical: 10,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
  },
  condPillActive: { backgroundColor: colors.violetPrimary, borderColor: colors.violetPrimary },
  condTxt: { color: colors.textSecondary, fontSize: 11, fontWeight: '800' },
});
