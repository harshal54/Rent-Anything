import React, { useCallback, useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Dimensions,
  Image,
  ScrollView,
  Share,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import { NativeStackScreenProps } from '@react-navigation/native-stack';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage } from '../../api/client';
import { AuroraButton, GlassCard, GlassInput } from '../../components/UI';
import { resolveMediaUrl } from '../../config/env';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { cardShadow, colors, radius } from '../../theme/tokens';
import { BookingReview, Product, QuoteBreakdown } from '../../types/models';
import { launchRazorpayCheckout } from '../../utils/checkout';

const { width: SCREEN_WIDTH } = Dimensions.get('window');

function formatDisplayDate(d: Date): string {
  return d.toLocaleString(undefined, {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export const ProductDetailsScreen: React.FC<NativeStackScreenProps<any, 'ProductDetails'>> = ({
  route,
  navigation,
}) => {
  const { offline } = useAuth();
  const { showAlert } = useAppAlert();
  const slug: string = route.params?.slug;
  const initialProduct: Product | undefined = route.params?.product;
  const [product, setProduct] = useState<Product | null>(initialProduct || null);
  const [loading, setLoading] = useState(!initialProduct);
  const [quantity, setQuantity] = useState(1);
  const [fav, setFav] = useState(false);
  const [durationPreset, setDurationPreset] = useState<1 | 3 | 7 | null>(3);

  const [startDate, setStartDate] = useState<Date>(() => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    d.setHours(10, 0, 0, 0);
    return d;
  });
  const [endDate, setEndDate] = useState<Date>(() => {
    const d = new Date();
    d.setDate(d.getDate() + 4);
    d.setHours(10, 0, 0, 0);
    return d;
  });

  const [quote, setQuote] = useState<{
    available_quantity: number;
    is_available: boolean;
    breakdown: QuoteBreakdown;
  } | null>(null);
  const [quoting, setQuoting] = useState(false);
  const [bookingLoading, setBookingLoading] = useState(false);
  const [eligibleReviewBookingId, setEligibleReviewBookingId] = useState<number | null>(null);
  const [myRating, setMyRating] = useState(5);
  const [myComment, setMyComment] = useState('');
  const [submittingReview, setSubmittingReview] = useState(false);

  const loadProductDetails = useCallback(async () => {
    try {
      const res = await apiRequest<{
        product: Product;
        eligible_review_booking_id?: number | null;
        my_review?: BookingReview | null;
      }>(`/products/${slug}`);
      setProduct(res.product);
      setEligibleReviewBookingId(res.eligible_review_booking_id ?? null);
      if (res.my_review) {
        setMyRating(res.my_review.rating);
        setMyComment(res.my_review.comment || '');
      }
    } catch (err) {
      if (!initialProduct) showAlert('Error', extractErrorMessage(err), 'error');
    } finally {
      setLoading(false);
    }
  }, [slug, initialProduct, showAlert]);

  useEffect(() => {
    loadProductDetails();
  }, [loadProductDetails]);

  const handleReviewSubmit = async () => {
    if (!eligibleReviewBookingId) return;
    setSubmittingReview(true);
    try {
      await apiRequest(`/bookings/${eligibleReviewBookingId}/review`, {
        method: 'POST',
        body: { rating: myRating, comment: myComment.trim() || undefined },
      });
      showAlert('Thank You!', 'Your rating and review have been saved.', 'success');
      await loadProductDetails();
    } catch (err) {
      showAlert('Review Error', extractErrorMessage(err), 'error');
    } finally {
      setSubmittingReview(false);
    }
  };

  const fetchQuote = useCallback(async () => {
    if (!product) return;
    setQuoting(true);
    try {
      const res = await apiRequest<{
        available_quantity: number;
        is_available: boolean;
        breakdown: QuoteBreakdown;
      }>('/bookings/quote', {
        method: 'POST',
        skipAuth: true,
        body: {
          product_id: product.id,
          start_at: startDate.toISOString(),
          end_at: endDate.toISOString(),
          quantity,
        },
      });
      setQuote(res);
    } catch {
      setQuote(null);
    } finally {
      setQuoting(false);
    }
  }, [product, startDate, endDate, quantity]);

  useEffect(() => {
    fetchQuote();
  }, [fetchQuote]);

  const applyPresetDays = (days: 1 | 3 | 7) => {
    setDurationPreset(days);
    setEndDate(new Date(startDate.getTime() + days * 24 * 3600000));
  };

  const shiftHours = (which: 'start' | 'end', hours: number) => {
    setDurationPreset(null);
    if (which === 'start') {
      const next = new Date(startDate.getTime() + hours * 3600000);
      if (next.getTime() <= Date.now()) return;
      setStartDate(next);
      if (endDate <= next) {
        setEndDate(new Date(next.getTime() + 24 * 3600000));
      }
    } else {
      const next = new Date(endDate.getTime() + hours * 3600000);
      if (next <= startDate) return;
      setEndDate(next);
    }
  };

  const handleBookAndPay = async () => {
    if (offline) {
      showAlert('Offline', 'Bookings and Razorpay payments require an active internet connection.', 'warning');
      return;
    }
    if (!product) return;

    setBookingLoading(true);
    try {
      const created = await apiRequest<{ booking: { id: number; booking_reference: string } }>(
        '/bookings',
        {
          method: 'POST',
          body: {
            product_id: product.id,
            start_at: startDate.toISOString(),
            end_at: endDate.toISOString(),
            quantity,
          },
        }
      );

      const orderRes = await apiRequest<{
        order_id: string;
        checkout_url: string;
      }>(`/payments/bookings/${created.booking.id}/order`, {
        method: 'POST',
        body: { idempotency_key: `rn-bkg-${created.booking.id}-${Date.now()}` },
      });

      const checkout = await launchRazorpayCheckout(orderRes.checkout_url, orderRes.order_id);
      if (checkout.paid) {
        showAlert(
          'Booking Paid & Submitted!',
          `Reference ${created.booking.booking_reference} sent to owner for confirmation.`,
          'success'
        );
      } else {
        showAlert(
          'Booking Saved',
          `Booking ${created.booking.booking_reference} created (status: ${checkout.status}).`,
          'info'
        );
      }
      navigation.navigate('BookingsTab');
    } catch (err) {
      showAlert('Booking Error', extractErrorMessage(err), 'error');
    } finally {
      setBookingLoading(false);
    }
  };

  if (loading || !product) {
    return (
      <SafeAreaView style={[styles.root, { justifyContent: 'center', alignItems: 'center' }]}>
        <ActivityIndicator size="large" color={colors.violetPrimary} />
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.root} edges={['top', 'left', 'right']}>
      <StatusBar style="dark" />
      <View style={styles.topBar}>
        <TouchableOpacity onPress={() => navigation.goBack()} style={styles.iconBtn}>
          <Ionicons name="arrow-back" size={20} color={colors.text} />
        </TouchableOpacity>
        <View style={styles.topRightRow}>
          <TouchableOpacity onPress={() => setFav((f) => !f)} style={styles.iconBtn}>
            <Ionicons
              name={fav ? 'heart' : 'heart-outline'}
              size={20}
              color={fav ? colors.rose : colors.text}
            />
          </TouchableOpacity>
          <TouchableOpacity
            onPress={() =>
              Share.share({
                message: `Rent ${product.title} from ₹${product.price_per_day}/day on RentAnything!`,
              })
            }
            style={styles.iconBtn}
          >
            <Ionicons name="share-social-outline" size={20} color={colors.violetPrimary} />
          </TouchableOpacity>
        </View>
      </View>

      <ScrollView contentContainerStyle={{ paddingBottom: 40 }}>
        <View style={styles.imageStage}>
          <ScrollView horizontal pagingEnabled showsHorizontalScrollIndicator={false}>
            {product.images?.length ? (
              product.images.map((img) => {
                const uri = resolveMediaUrl(img.file_path);
                return uri ? (
                  <Image key={img.id} source={{ uri }} style={styles.heroImg} resizeMode="cover" />
                ) : null;
              })
            ) : (
              <View style={styles.heroPlaceholder}>
                <Ionicons name="cube-outline" size={56} color={colors.violetBright} />
              </View>
            )}
          </ScrollView>
        </View>

        <View style={{ padding: 16, gap: 14 }}>
          <View>
            <Text style={styles.title}>{product.title}</Text>
            <View style={styles.ratingRow}>
              <Ionicons name="star" size={15} color={colors.amber} />
              <Text style={styles.ratingText}>
                {Number(product.avg_rating || 4.8).toFixed(1)} ({product.total_reviews || 0} reviews)
              </Text>
              <Text style={styles.locationInline}>• {product.city}</Text>
            </View>
          </View>

          {/* Dual Price Stat Cards */}
          <View style={styles.dualPriceRow}>
            <View style={styles.rentPillCard}>
              <Text style={styles.rentPillLabel}>Rent from</Text>
              <Text style={styles.rentPillPrice}>
                ₹{Number(product.price_per_day).toFixed(0)}
                <Text style={styles.rentPillUnit}> / day</Text>
              </Text>
            </View>
            <View style={styles.depositPillCard}>
              <Text style={styles.depositPillLabel}>
                {Number(product.security_deposit) > 0 ? 'Refundable Deposit' : 'Zero Deposit'}
              </Text>
              <Text style={styles.depositPillPrice}>
                ₹{Number(product.security_deposit || 0).toFixed(0)}
              </Text>
            </View>
          </View>

          {/* Rental Duration Preset Pills */}
          <GlassCard>
            <Text style={styles.sectionTitle}>Rental Duration</Text>
            <View style={styles.presetRow}>
              {([1, 3, 7] as const).map((days) => {
                const active = durationPreset === days;
                return (
                  <TouchableOpacity
                    key={days}
                    onPress={() => applyPresetDays(days)}
                    style={[styles.presetPill, active && styles.presetPillActive]}
                  >
                    <Text style={[styles.presetTxt, active && styles.presetTxtActive]}>
                      {days} {days === 1 ? 'Day' : 'Days'}
                    </Text>
                  </TouchableOpacity>
                );
              })}
            </View>

            <View style={styles.stepperBlock}>
              <Text style={styles.stepperLabel}>Pickup: {formatDisplayDate(startDate)}</Text>
              <View style={styles.stepperBtns}>
                <TouchableOpacity onPress={() => shiftHours('start', -6)} style={styles.stepBtn}>
                  <Text style={styles.stepBtnTxt}>-6h</Text>
                </TouchableOpacity>
                <TouchableOpacity onPress={() => shiftHours('start', 6)} style={styles.stepBtn}>
                  <Text style={styles.stepBtnTxt}>+6h</Text>
                </TouchableOpacity>
                <TouchableOpacity onPress={() => shiftHours('start', 24)} style={styles.stepBtn}>
                  <Text style={styles.stepBtnTxt}>+1d</Text>
                </TouchableOpacity>
              </View>
            </View>

            <View style={styles.stepperBlock}>
              <Text style={styles.stepperLabel}>Return: {formatDisplayDate(endDate)}</Text>
              <View style={styles.stepperBtns}>
                <TouchableOpacity onPress={() => shiftHours('end', -6)} style={styles.stepBtn}>
                  <Text style={styles.stepBtnTxt}>-6h</Text>
                </TouchableOpacity>
                <TouchableOpacity onPress={() => shiftHours('end', 6)} style={styles.stepBtn}>
                  <Text style={styles.stepBtnTxt}>+6h</Text>
                </TouchableOpacity>
                <TouchableOpacity onPress={() => shiftHours('end', 24)} style={styles.stepBtn}>
                  <Text style={styles.stepBtnTxt}>+1d</Text>
                </TouchableOpacity>
              </View>
            </View>

            <View style={styles.qtyRow}>
              <Text style={styles.stepperLabel}>Quantity (Stock {product.quantity})</Text>
              <View style={styles.qtyBox}>
                <TouchableOpacity
                  onPress={() => setQuantity((q) => Math.max(1, q - 1))}
                  style={styles.qtyBtn}
                >
                  <Text style={styles.qtyBtnTxt}>−</Text>
                </TouchableOpacity>
                <Text style={styles.qtyVal}>{quantity}</Text>
                <TouchableOpacity
                  onPress={() => setQuantity((q) => Math.min(product.quantity, q + 1))}
                  style={styles.qtyBtn}
                >
                  <Text style={styles.qtyBtnTxt}>+</Text>
                </TouchableOpacity>
              </View>
            </View>
          </GlassCard>

          {/* Price Breakdown Receipt Card */}
          <GlassCard>
            <Text style={styles.sectionTitle}>Price Breakdown</Text>
            {quoting ? (
              <ActivityIndicator color={colors.violetPrimary} style={{ marginVertical: 12 }} />
            ) : quote ? (
              <View style={{ gap: 6 }}>
                <View style={styles.specRow}>
                  <Text style={styles.specKey}>Availability</Text>
                  <Text
                    style={{
                      color: quote.is_available ? colors.emerald : colors.rose,
                      fontWeight: '700',
                    }}
                  >
                    {quote.is_available ? `${quote.available_quantity} unit(s) ready` : 'Unavailable'}
                  </Text>
                </View>
                <View style={styles.specRow}>
                  <Text style={styles.specKey}>
                    Rental ({quote.breakdown.billed_units} {quote.breakdown.billing_unit}(s))
                  </Text>
                  <Text style={styles.specVal}>₹{quote.breakdown.rental_amount.toFixed(2)}</Text>
                </View>
                {quote.breakdown.security_deposit_amount > 0 && (
                  <View style={styles.specRow}>
                    <Text style={styles.specKey}>Refundable Deposit</Text>
                    <Text style={styles.specVal}>
                      ₹{quote.breakdown.security_deposit_amount.toFixed(2)}
                    </Text>
                  </View>
                )}
                <View style={styles.specRow}>
                  <Text style={styles.specKey}>Late Fee Rate</Text>
                  <Text style={styles.specVal}>₹{Number(product.late_fee_per_day).toFixed(0)}/day</Text>
                </View>
                <View style={[styles.specRow, styles.totalRow]}>
                  <Text style={styles.totalLabel}>Total Payable</Text>
                  <Text style={styles.totalVal}>₹{quote.breakdown.total_payable.toFixed(2)}</Text>
                </View>
              </View>
            ) : null}

            <AuroraButton
              title={quote && !quote.is_available ? 'Unavailable for Dates' : 'Book & Pay via Razorpay'}
              icon="card-outline"
              disabled={!quote?.is_available}
              loading={bookingLoading}
              onPress={handleBookAndPay}
              style={{ marginTop: 16 }}
            />
          </GlassCard>

          <GlassCard>
            <Text style={styles.sectionTitle}>Details & Pickup</Text>
            <Text style={styles.desc}>{product.description}</Text>
            <Text style={styles.pickupLine}>
              <Ionicons name="location-outline" size={14} color={colors.violetPrimary} />{' '}
              {product.location_address}, {product.city}
            </Text>
            {product.specifications_json && (
              <View style={styles.specBox}>
                {Object.entries(product.specifications_json).map(([k, v]) => (
                  <View key={k} style={styles.specRow}>
                    <Text style={styles.specKey}>{k}</Text>
                    <Text style={styles.specVal}>{String(v)}</Text>
                  </View>
                ))}
              </View>
            )}
          </GlassCard>

          {eligibleReviewBookingId ? (
            <GlassCard>
              <Text style={styles.sectionTitle}>Rate Your Rental ({myRating}/5 ★)</Text>
              <Text style={styles.reviewSubNote}>
                You returned this item—share your experience with future renters.
              </Text>
              <View style={styles.starsRow}>
                {[1, 2, 3, 4, 5].map((n) => (
                  <TouchableOpacity key={n} onPress={() => setMyRating(n)}>
                    <Ionicons
                      name={n <= myRating ? 'star' : 'star-outline'}
                      size={28}
                      color={colors.amber}
                    />
                  </TouchableOpacity>
                ))}
              </View>
              <GlassInput
                placeholder="Write a review about condition, pickup, and performance..."
                value={myComment}
                onChangeText={setMyComment}
                multiline
              />
              <AuroraButton
                title="Submit Rating & Review"
                icon="star-outline"
                loading={submittingReview}
                onPress={handleReviewSubmit}
              />
            </GlassCard>
          ) : null}

          <GlassCard>
            <Text style={styles.sectionTitle}>
              Verified Reviews ({product.total_reviews || 0})
            </Text>
            {product.reviews && product.reviews.length > 0 ? (
              product.reviews.map((rev) => (
                <View key={rev.id} style={styles.reviewItem}>
                  <Text style={styles.reviewHeader}>
                    {rev.buyer?.name || 'Verified Renter'} • {'★'.repeat(rev.rating)}
                  </Text>
                  {rev.comment ? <Text style={styles.reviewText}>{rev.comment}</Text> : null}
                </View>
              ))
            ) : (
              <Text style={styles.reviewText}>
                No reviews yet. Reviews can be submitted once a buyer rents and returns this item.
              </Text>
            )}
          </GlassCard>
        </View>
      </ScrollView>
    </SafeAreaView>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  topBar: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 16,
    paddingVertical: 10,
  },
  topRightRow: { flexDirection: 'row', gap: 10 },
  iconBtn: {
    width: 38,
    height: 38,
    borderRadius: 19,
    backgroundColor: colors.white,
    borderWidth: 1,
    borderColor: colors.border,
    alignItems: 'center',
    justifyContent: 'center',
    ...cardShadow,
  },
  imageStage: {
    marginHorizontal: 16,
    borderRadius: 22,
    overflow: 'hidden',
    backgroundColor: colors.surfaceMuted,
  },
  heroImg: { width: SCREEN_WIDTH - 32, height: 230 },
  heroPlaceholder: {
    width: SCREEN_WIDTH - 32,
    height: 210,
    alignItems: 'center',
    justifyContent: 'center',
  },
  title: { color: colors.text, fontSize: 22, fontWeight: '800' },
  ratingRow: { flexDirection: 'row', alignItems: 'center', gap: 5, marginTop: 4 },
  ratingText: { color: colors.text, fontSize: 13, fontWeight: '700' },
  locationInline: { color: colors.textMuted, fontSize: 13 },
  dualPriceRow: { flexDirection: 'row', gap: 10 },
  rentPillCard: {
    flex: 1,
    backgroundColor: colors.white,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 12,
    ...cardShadow,
  },
  rentPillLabel: { color: colors.textMuted, fontSize: 11, fontWeight: '600' },
  rentPillPrice: { color: colors.text, fontSize: 20, fontWeight: '800', marginTop: 2 },
  rentPillUnit: { fontSize: 12, fontWeight: '600', color: colors.textMuted },
  depositPillCard: {
    flex: 1,
    backgroundColor: colors.lavenderTint,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.lavenderBorder,
    padding: 12,
  },
  depositPillLabel: { color: colors.violetPrimary, fontSize: 11, fontWeight: '700' },
  depositPillPrice: { color: colors.violetPrimary, fontSize: 20, fontWeight: '800', marginTop: 2 },
  sectionTitle: { color: colors.text, fontSize: 16, fontWeight: '800', marginBottom: 10 },
  presetRow: { flexDirection: 'row', gap: 10, marginBottom: 14 },
  presetPill: {
    flex: 1,
    paddingVertical: 10,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
  },
  presetPillActive: {
    backgroundColor: colors.lavenderTint,
    borderColor: colors.violetPrimary,
  },
  presetTxt: { color: colors.textSecondary, fontSize: 12, fontWeight: '700' },
  presetTxtActive: { color: colors.violetPrimary, fontWeight: '800' },
  stepperBlock: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 10,
  },
  stepperLabel: { color: colors.textSecondary, fontSize: 12, fontWeight: '600', flex: 1 },
  stepperBtns: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  stepBtn: {
    backgroundColor: colors.lavenderTint,
    borderRadius: 10,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  stepBtnTxt: { color: colors.violetPrimary, fontSize: 12, fontWeight: '700' },
  qtyRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 4 },
  qtyBox: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surfaceMuted,
    borderRadius: radius.pill,
    padding: 3,
    gap: 8,
  },
  qtyBtn: {
    width: 28,
    height: 28,
    borderRadius: 14,
    backgroundColor: colors.white,
    alignItems: 'center',
    justifyContent: 'center',
  },
  qtyBtnTxt: { color: colors.violetPrimary, fontWeight: '800', fontSize: 16 },
  qtyVal: { color: colors.text, fontWeight: '800', fontSize: 14, paddingHorizontal: 4 },
  specRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 4 },
  specKey: { color: colors.textMuted, fontSize: 13 },
  specVal: { color: colors.text, fontSize: 13, fontWeight: '700' },
  totalRow: { borderTopWidth: 1, borderTopColor: colors.border, marginTop: 6, paddingTop: 10 },
  totalLabel: { color: colors.text, fontSize: 15, fontWeight: '800' },
  totalVal: { color: colors.violetPrimary, fontSize: 20, fontWeight: '800' },
  desc: { color: colors.textSecondary, fontSize: 13, lineHeight: 20 },
  pickupLine: { color: colors.violetPrimary, fontSize: 12, fontWeight: '700', marginTop: 10 },
  specBox: { marginTop: 10, paddingTop: 10, borderTopWidth: 1, borderTopColor: colors.border },
  reviewItem: { paddingVertical: 8, borderTopWidth: 1, borderTopColor: colors.border },
  reviewHeader: { color: colors.amber, fontSize: 13, fontWeight: '700' },
  reviewText: { color: colors.textSecondary, fontSize: 12, marginTop: 3 },
  reviewSubNote: { color: colors.textMuted, fontSize: 12, marginBottom: 10 },
  starsRow: { flexDirection: 'row', gap: 10, marginBottom: 12 },
});
