import React, { useCallback, useEffect, useState } from 'react';
import {
  FlatList,
  Image,
  Modal,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage } from '../../api/client';
import {
  AuroraButton,
  EmptyState,
  GlassCard,
  GlassInput,
  StatusBadge,
} from '../../components/UI';
import { resolveMediaUrl } from '../../config/env';
import { useAppAlert } from '../../context/AlertContext';
import { cardShadow, colors, gradients, radius } from '../../theme/tokens';
import { Booking } from '../../types/models';
import { launchRazorpayCheckout } from '../../utils/checkout';

export const BuyerBookingsScreen: React.FC = () => {
  const { showAlert } = useAppAlert();
  const [bookings, setBookings] = useState<Booking[]>([]);
  const [filter, setFilter] = useState<'all' | 'active' | 'completed'>('all');
  const [refreshing, setRefreshing] = useState(false);
  const [selected, setSelected] = useState<Booking | null>(null);
  const [reasonText, setReasonText] = useState('');
  const [rating, setRating] = useState(5);
  const [reviewComment, setReviewComment] = useState('');
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const res = await apiRequest<{ data: Booking[] }>('/bookings');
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

  const filtered = bookings.filter((b) => {
    if (filter === 'active') {
      return ['confirmed', 'ready_for_pickup', 'rented_out', 'overdue', 'pending_payment', 'pending_owner_approval'].includes(
        b.status
      );
    }
    if (filter === 'completed') return b.status === 'completed';
    return true;
  });

  const payBooking = async (booking: Booking) => {
    setBusy(true);
    try {
      const orderRes = await apiRequest<{ order_id: string; checkout_url: string }>(
        `/payments/bookings/${booking.id}/order`,
        {
          method: 'POST',
          body: { idempotency_key: `rn-pay-${booking.id}-${Date.now()}` },
        }
      );
      const res = await launchRazorpayCheckout(orderRes.checkout_url, orderRes.order_id);
      showAlert('Payment Status', res.paid ? 'Payment captured!' : `Status: ${res.status}`, res.paid ? 'success' : 'info');
      setSelected(null);
      await load();
    } catch (err) {
      showAlert('Payment Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const payLateCharge = async (chargeId: number) => {
    setBusy(true);
    try {
      const orderRes = await apiRequest<{ order_id: string; checkout_url: string }>(
        `/payments/late-charges/${chargeId}/order`,
        {
          method: 'POST',
          body: { idempotency_key: `rn-late-${chargeId}-${Date.now()}` },
        }
      );
      const res = await launchRazorpayCheckout(orderRes.checkout_url, orderRes.order_id);
      showAlert('Late Fee', res.paid ? 'Late fee settled!' : `Status: ${res.status}`, res.paid ? 'success' : 'info');
      setSelected(null);
      await load();
    } catch (err) {
      showAlert('Late Fee Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const extendBookingOneDay = async (booking: Booking) => {
    setBusy(true);
    try {
      const nextEnd = new Date(new Date(booking.end_at).getTime() + 24 * 3600000);
      await apiRequest(`/bookings/${booking.id}/extend`, {
        method: 'POST',
        body: { end_at: nextEnd.toISOString() },
      });
      showAlert('Extended', 'Rental window extended by 1 day.', 'success');
      setSelected(null);
      await load();
    } catch (err) {
      showAlert('Extend Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const cancelBooking = async (booking: Booking) => {
    setBusy(true);
    try {
      await apiRequest(`/bookings/${booking.id}/cancel`, {
        method: 'POST',
        body: { reason: reasonText.trim() || 'Cancelled by buyer from mobile app' },
      });
      showAlert('Cancelled', 'Booking cancelled.', 'success');
      setReasonText('');
      setSelected(null);
      await load();
    } catch (err) {
      showAlert('Cancel Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const submitReview = async (booking: Booking) => {
    setBusy(true);
    try {
      await apiRequest(`/bookings/${booking.id}/review`, {
        method: 'POST',
        body: { rating, comment: reviewComment.trim() || undefined },
      });
      showAlert('Review Submitted', 'Thank you for rating your rental!', 'success');
      setReviewComment('');
      setSelected(null);
      await load();
    } catch (err) {
      showAlert('Review Error', extractErrorMessage(err), 'error');
    } finally {
      setBusy(false);
    }
  };

  const openDetail = async (item: Booking) => {
    const hydrateReview = (b: Booking) => {
      setRating(b.review?.rating ?? 5);
      setReviewComment(b.review?.comment ?? '');
    };
    hydrateReview(item);
    try {
      const res = await apiRequest<{ booking: Booking }>(`/bookings/${item.id}`);
      setSelected(res.booking);
      hydrateReview(res.booking);
    } catch {
      setSelected(item);
    }
  };

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <LinearGradient colors={gradients.headerPurple} style={styles.headerBanner}>
        <Text style={styles.mono}>RENTAL ORDERS</Text>
        <Text style={styles.title}>My Bookings</Text>
        <View style={styles.tabsRow}>
          {(['all', 'active', 'completed'] as const).map((t) => {
            const active = filter === t;
            return (
              <TouchableOpacity
                key={t}
                onPress={() => setFilter(t)}
                style={[styles.tabPill, active && styles.tabPillActive]}
              >
                <Text style={[styles.tabText, active && styles.tabTextActive]}>
                  {t.toUpperCase()}
                </Text>
              </TouchableOpacity>
            );
          })}
        </View>
      </LinearGradient>

      <FlatList
        data={filtered}
        keyExtractor={(item) => String(item.id)}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={load} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 32 }}
        ListEmptyComponent={
          <EmptyState
            icon="bag-check-outline"
            title="No Bookings Found"
            subtitle="Explore gear on the Home tab to book with instant Razorpay checkout."
          />
        }
        renderItem={({ item }) => {
          const thumb = resolveMediaUrl(item.product?.images?.[0]?.file_path);
          return (
            <TouchableOpacity activeOpacity={0.9} onPress={() => openDetail(item)}>
              <GlassCard>
                <View style={styles.itemTopRow}>
                  <View style={styles.thumbBox}>
                    {thumb ? (
                      <Image source={{ uri: thumb }} style={styles.thumbImg} />
                    ) : (
                      <Ionicons name="cube-outline" size={24} color={colors.violetPrimary} />
                    )}
                  </View>
                  <View style={{ flex: 1 }}>
                    <View style={styles.rowBetween}>
                      <Text style={styles.refText}>{item.booking_reference}</Text>
                      <StatusBadge status={item.status} />
                    </View>
                    <Text style={styles.prodTitle} numberOfLines={1}>
                      {item.product?.title || 'Rental Item'}
                    </Text>
                    <Text style={styles.datesText}>
                      {new Date(item.start_at).toLocaleDateString()} →{' '}
                      {new Date(item.end_at).toLocaleDateString()} • Qty {item.quantity}
                    </Text>
                  </View>
                </View>

                <View style={styles.receiptFooter}>
                  <Text style={styles.totalTxt}>₹{Number(item.total_payable).toFixed(0)}</Text>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    {item.status === 'completed' && (
                      <View style={styles.rateBadge}>
                        <Ionicons name="star" size={12} color={colors.amber} />
                        <Text style={styles.rateBadgeTxt}>
                          {item.review ? `Rated ${item.review.rating}/5` : 'Rate & Review'}
                        </Text>
                      </View>
                    )}
                    <Text style={styles.manageLink}>Manage Order ›</Text>
                  </View>
                </View>
              </GlassCard>
            </TouchableOpacity>
          );
        }}
      />

      <Modal visible={Boolean(selected)} animationType="slide" transparent>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <ScrollView>
              <View style={styles.rowBetween}>
                <Text style={styles.modalTitle}>{selected?.booking_reference}</Text>
                <TouchableOpacity onPress={() => setSelected(null)}>
                  <Ionicons name="close" size={24} color={colors.text} />
                </TouchableOpacity>
              </View>
              {selected && (
                <View style={{ gap: 12, marginTop: 12 }}>
                  <StatusBadge status={selected.status} />
                  <Text style={styles.prodTitle}>{selected.product?.title}</Text>

                  <View style={styles.receiptBox}>
                    <View style={styles.rowBetween}>
                      <Text style={styles.receiptLbl}>Rental Amount</Text>
                      <Text style={styles.receiptVal}>₹{selected.rental_amount}</Text>
                    </View>
                    {Number(selected.security_deposit_amount) > 0 && (
                      <View style={styles.rowBetween}>
                        <Text style={styles.receiptLbl}>Refundable Deposit</Text>
                        <Text style={styles.receiptVal}>₹{selected.security_deposit_amount}</Text>
                      </View>
                    )}
                    <View style={[styles.rowBetween, styles.receiptTotalRow]}>
                      <Text style={styles.receiptTotalLbl}>Total Payable</Text>
                      <Text style={styles.receiptTotalVal}>₹{selected.total_payable}</Text>
                    </View>
                  </View>

                  {selected.status === 'pending_payment' && (
                    <AuroraButton
                      title="Proceed to Pay via Razorpay →"
                      loading={busy}
                      onPress={() => payBooking(selected)}
                    />
                  )}

                  {selected.late_return_charges
                    ?.filter((c) => c.status === 'pending')
                    .map((c) => (
                      <AuroraButton
                        key={c.id}
                        variant="danger"
                        title={`Pay Late Fee ₹${c.calculated_amount} (${c.overdue_days}d)`}
                        loading={busy}
                        onPress={() => payLateCharge(c.id)}
                      />
                    ))}

                  {['confirmed', 'ready_for_pickup', 'rented_out'].includes(selected.status) && (
                    <AuroraButton
                      variant="secondary"
                      title="Extend Return (+1 Day)"
                      loading={busy}
                      onPress={() => extendBookingOneDay(selected)}
                    />
                  )}

                  {selected.status === 'completed' && (
                    <View style={styles.reviewBox}>
                      <Text style={styles.subTitle}>Leave a Review ({rating}/5 ★)</Text>
                      <View style={styles.starsRow}>
                        {[1, 2, 3, 4, 5].map((n) => (
                          <TouchableOpacity key={n} onPress={() => setRating(n)}>
                            <Ionicons
                              name={n <= rating ? 'star' : 'star-outline'}
                              size={26}
                              color={colors.amber}
                            />
                          </TouchableOpacity>
                        ))}
                      </View>
                      <GlassInput
                        placeholder="Share how the equipment performed..."
                        value={reviewComment}
                        onChangeText={setReviewComment}
                      />
                      <AuroraButton
                        title={selected.review ? 'Update Review' : 'Submit Review'}
                        loading={busy}
                        onPress={() => submitReview(selected)}
                      />
                    </View>
                  )}

                  {['pending_payment', 'payment_completed', 'pending_owner_approval', 'confirmed'].includes(
                    selected.status
                  ) && (
                    <View style={{ marginTop: 4 }}>
                      <GlassInput
                        label="Cancellation Reason"
                        placeholder="Optional reason..."
                        value={reasonText}
                        onChangeText={setReasonText}
                      />
                      <AuroraButton
                        variant="outline"
                        title="Cancel Booking"
                        loading={busy}
                        onPress={() => cancelBooking(selected)}
                      />
                    </View>
                  )}
                </View>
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
  headerBanner: {
    paddingTop: 54,
    paddingBottom: 18,
    paddingHorizontal: 18,
    borderBottomLeftRadius: 26,
    borderBottomRightRadius: 26,
  },
  mono: { color: colors.violetSoftText, fontSize: 10, fontWeight: '700', letterSpacing: 1.5 },
  title: { color: colors.white, fontSize: 24, fontWeight: '800', marginTop: 4 },
  tabsRow: { flexDirection: 'row', gap: 8, marginTop: 14 },
  tabPill: {
    paddingHorizontal: 14,
    paddingVertical: 6,
    borderRadius: radius.pill,
    backgroundColor: 'rgba(255,255,255,0.16)',
  },
  tabPillActive: { backgroundColor: colors.white },
  tabText: { color: colors.violetSoftText, fontSize: 11, fontWeight: '700' },
  tabTextActive: { color: colors.violetPrimary, fontWeight: '800' },
  itemTopRow: { flexDirection: 'row', gap: 12, alignItems: 'center' },
  thumbBox: {
    width: 60,
    height: 60,
    borderRadius: 14,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  thumbImg: { width: '100%', height: '100%' },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  refText: { color: colors.violetPrimary, fontSize: 11, fontWeight: '800' },
  prodTitle: { color: colors.text, fontSize: 15, fontWeight: '800', marginTop: 3 },
  datesText: { color: colors.textMuted, fontSize: 12, marginTop: 2 },
  receiptFooter: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginTop: 12,
    paddingTop: 10,
    borderTopWidth: 1,
    borderTopColor: colors.border,
  },
  totalTxt: { color: colors.text, fontSize: 17, fontWeight: '800' },
  rateBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    backgroundColor: colors.yellowSoft,
    paddingHorizontal: 9,
    paddingVertical: 4,
    borderRadius: radius.pill,
  },
  rateBadgeTxt: { color: colors.violetDark, fontSize: 11, fontWeight: '800' },
  manageLink: { color: colors.violetPrimary, fontSize: 13, fontWeight: '700' },
  modalBackdrop: {
    flex: 1,
    backgroundColor: 'rgba(17, 24, 39, 0.55)',
    justifyContent: 'flex-end',
  },
  modalCard: {
    maxHeight: '85%',
    backgroundColor: colors.white,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    padding: 20,
    ...cardShadow,
  },
  modalTitle: { color: colors.text, fontSize: 18, fontWeight: '800' },
  receiptBox: {
    backgroundColor: colors.surfaceMuted,
    borderRadius: 14,
    padding: 12,
    gap: 6,
  },
  receiptLbl: { color: colors.textMuted, fontSize: 13 },
  receiptVal: { color: colors.text, fontSize: 13, fontWeight: '700' },
  receiptTotalRow: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 8, marginTop: 4 },
  receiptTotalLbl: { color: colors.text, fontSize: 15, fontWeight: '800' },
  receiptTotalVal: { color: colors.violetPrimary, fontSize: 18, fontWeight: '800' },
  reviewBox: { marginTop: 4, paddingTop: 10, borderTopWidth: 1, borderTopColor: colors.border },
  subTitle: { color: colors.text, fontSize: 14, fontWeight: '700', marginBottom: 6 },
  starsRow: { flexDirection: 'row', gap: 10, marginBottom: 10 },
});
