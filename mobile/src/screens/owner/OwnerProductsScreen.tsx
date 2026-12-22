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
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage, extractFieldErrors } from '../../api/client';
import {
  AuroraButton,
  EmptyState,
  GlassCard,
  GlassInput,
  StatusBadge,
} from '../../components/UI';
import { resolveMediaUrl } from '../../config/env';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import { cardShadow, colors, gradients, radius } from '../../theme/tokens';
import { Category, Product, ProductImage } from '../../types/models';

function specsJsonToText(specs?: Record<string, string> | null): string {
  if (!specs) return '';
  return Object.entries(specs)
    .map(([k, v]) => `${k}: ${v}`)
    .join('\n');
}

export const OwnerProductsScreen: React.FC = () => {
  const { user } = useAuth();
  const { showAlert } = useAppAlert();
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [refreshing, setRefreshing] = useState(false);
  const [modalOpen, setModalOpen] = useState(false);
  const [editingProduct, setEditingProduct] = useState<Product | null>(null);
  const [saving, setSaving] = useState(false);

  const [title, setTitle] = useState('');
  const [categoryId, setCategoryId] = useState<number>(1);
  const [subcategoryId, setSubcategoryId] = useState<number | null>(null);
  const [description, setDescription] = useState('');
  const [specifications, setSpecifications] = useState('');
  const [pricePerDay, setPricePerDay] = useState('');
  const [pricePerHour, setPricePerHour] = useState('');
  const [deposit, setDeposit] = useState('0');
  const [lateFee, setLateFee] = useState('0');
  const [quantity, setQuantity] = useState('1');
  const [minHours, setMinHours] = useState('24');
  const [maxDays, setMaxDays] = useState('30');
  const [address, setAddress] = useState('');
  const [city, setCity] = useState('');
  const [pickupInstr, setPickupInstr] = useState('');
  const [returnInstr, setReturnInstr] = useState('');
  const [existingImages, setExistingImages] = useState<ProductImage[]>([]);
  const [deletedImageIds, setDeletedImageIds] = useState<number[]>([]);
  const [pickedImages, setPickedImages] = useState<Array<{ uri: string; name: string; type: string }>>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const clearError = (key: string) =>
    setErrors((prev) => (prev[key] ? { ...prev, [key]: '' } : prev));

  const resetForm = (fallbackCatId?: number) => {
    setEditingProduct(null);
    setTitle('');
    setCategoryId(fallbackCatId || categories[0]?.id || 1);
    setSubcategoryId(null);
    setDescription('');
    setSpecifications('');
    setPricePerDay('');
    setPricePerHour('');
    setDeposit('0');
    setLateFee('0');
    setQuantity('1');
    setMinHours('24');
    setMaxDays('30');
    setAddress('');
    setCity('');
    setPickupInstr('');
    setReturnInstr('');
    setExistingImages([]);
    setDeletedImageIds([]);
    setPickedImages([]);
    setErrors({});
  };

  const openCreateModal = () => {
    resetForm();
    setModalOpen(true);
  };

  const openEditModal = (product: Product) => {
    setEditingProduct(product);
    setTitle(product.title || '');
    setCategoryId(product.category_id);
    setSubcategoryId(product.subcategory_id ?? null);
    setDescription(product.description || '');
    setSpecifications(specsJsonToText(product.specifications_json));
    setPricePerDay(String(Number(product.price_per_day || 0)));
    setPricePerHour(product.price_per_hour ? String(Number(product.price_per_hour)) : '');
    setDeposit(String(Number(product.security_deposit || 0)));
    setLateFee(String(Number(product.late_fee_per_day || 0)));
    setQuantity(String(product.quantity || 1));
    setMinHours(String(product.min_rental_hours || 24));
    setMaxDays(String(product.max_rental_days || 30));
    setAddress(product.location_address || '');
    setCity(product.city || '');
    setPickupInstr(product.pickup_instructions || '');
    setReturnInstr(product.return_instructions || '');
    setExistingImages(product.images || []);
    setDeletedImageIds([]);
    setPickedImages([]);
    setErrors({});
    setModalOpen(true);
  };

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const [prodRes, catRes] = await Promise.all([
        apiRequest<{ data: Product[] }>('/owner/products'),
        apiRequest<{ categories: Category[] }>('/categories', { skipAuth: true }),
      ]);
      setProducts(prodRes.data || []);
      setCategories(catRes.categories || []);
      if (catRes.categories?.length) {
        setCategoryId((prev) => prev || catRes.categories[0].id);
      }
    } catch (err) {
      showAlert('Load Error', extractErrorMessage(err), 'error');
    } finally {
      setRefreshing(false);
    }
  }, [showAlert]);

  useEffect(() => {
    load();
  }, [load]);

  const pickPhotos = async () => {
    const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) {
      showAlert('Permission Needed', 'Gallery permission is required to pick product photos.', 'warning');
      return;
    }
    const res = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      allowsMultipleSelection: true,
      quality: 0.8,
    });
    if (!res.canceled) {
      const next = res.assets.map((a, idx) => ({
        uri: a.uri,
        name: a.fileName || `product-${Date.now()}-${idx}.jpg`,
        type: a.mimeType || 'image/jpeg',
      }));
      setPickedImages((prev) => [...prev, ...next]);
    }
  };

  const takePhoto = async () => {
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) {
      showAlert('Permission Needed', 'Camera permission is required to capture product photos.', 'warning');
      return;
    }
    const res = await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.8 });
    if (!res.canceled && res.assets[0]) {
      const a = res.assets[0];
      setPickedImages((prev) => [
        ...prev,
        {
          uri: a.uri,
          name: a.fileName || `product-${Date.now()}.jpg`,
          type: a.mimeType || 'image/jpeg',
        },
      ]);
    }
  };

  const markExistingImageRemoved = (imageId: number) => {
    setExistingImages((prev) => prev.filter((img) => img.id !== imageId));
    setDeletedImageIds((prev) => (prev.includes(imageId) ? prev : [...prev, imageId]));
  };

  const removePickedImage = (index: number) => {
    setPickedImages((prev) => prev.filter((_, idx) => idx !== index));
  };

  const handleSave = async () => {
    const nextErrors: Record<string, string> = {};
    if (!title.trim()) nextErrors.title = 'Product name is required.';
    else if (title.trim().length < 3) nextErrors.title = 'Product name must be at least 3 characters.';

    if (!description.trim()) nextErrors.description = 'Description is required.';
    else if (description.trim().length < 10) {
      nextErrors.description = 'Description must be at least 10 characters.';
    }

    const dayNum = Number(pricePerDay);
    if (!pricePerDay.trim()) nextErrors.price_per_day = 'Daily rental price is required.';
    else if (!dayNum || dayNum < 1) nextErrors.price_per_day = 'Enter a daily price of at least ₹1.';

    const qtyNum = Number(quantity);
    if (!quantity.trim() || !Number.isInteger(qtyNum) || qtyNum < 1) {
      nextErrors.quantity = 'Enter a valid quantity (min 1).';
    }

    const minH = Number(minHours);
    if (!minHours.trim() || minH < 1) nextErrors.min_rental_hours = 'Min rental hours must be at least 1.';

    const maxD = Number(maxDays);
    if (!maxDays.trim() || maxD < 1) nextErrors.max_rental_days = 'Max rental days must be at least 1.';

    if (!address.trim()) nextErrors.location_address = 'Pickup street address is required.';
    if (!city.trim()) nextErrors.city = 'City is required.';

    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    setErrors({});
    setSaving(true);
    try {
      const form = new FormData();
      form.append('title', String(title.trim()));
      form.append('category_id', String(categoryId));
      if (subcategoryId) {
        form.append('subcategory_id', String(subcategoryId));
      }
      form.append('description', String(description.trim()));
      if (specifications.trim() || editingProduct) {
        form.append('specifications', specifications.trim());
      }
      form.append('price_per_day', String(pricePerDay));
      if (pricePerHour.trim()) {
        form.append('price_per_hour', String(pricePerHour.trim()));
      }
      form.append('security_deposit', String(deposit.trim() || '0'));
      form.append('late_fee_per_day', String(lateFee || '0'));
      form.append('quantity', String(quantity || '1'));
      form.append('min_rental_hours', String(minHours || '24'));
      form.append('max_rental_days', String(maxDays || '30'));
      form.append('location_address', String(address.trim()));
      form.append('city', String(city.trim()));
      if (pickupInstr.trim() || editingProduct) {
        form.append('pickup_instructions', pickupInstr.trim());
      }
      if (returnInstr.trim() || editingProduct) {
        form.append('return_instructions', returnInstr.trim());
      }
      if (!editingProduct) {
        form.append('submit_for_approval', '1');
      }

      deletedImageIds.forEach((id, idx) => {
        form.append(`delete_image_ids[${idx}]`, String(id));
      });

      pickedImages.forEach((img, index) => {
        if (img && img.uri) {
          form.append(`images[${index}]`, {
            uri: img.uri,
            name: img.name || `product-${Date.now()}-${index}.jpg`,
            type: img.type || 'image/jpeg',
          } as any);
        }
      });

      const endpoint = editingProduct ? `/owner/products/${editingProduct.id}` : '/owner/products';
      await apiRequest(endpoint, {
        method: 'POST',
        body: form,
        isMultipart: true,
      });

      showAlert(
        editingProduct ? 'Product Updated' : 'Submitted',
        editingProduct
          ? 'Your product details and photos have been updated.'
          : 'Product created and sent to Admin for approval.',
        'success'
      );
      setModalOpen(false);
      resetForm();
      await load();
    } catch (err) {
      const fieldErrs = extractFieldErrors(err);
      if (Object.keys(fieldErrs).length > 0) {
        setErrors(fieldErrs);
      } else {
        showAlert(editingProduct ? 'Update Failed' : 'Create Failed', extractErrorMessage(err), 'error');
      }
    } finally {
      setSaving(false);
    }
  };

  const toggleActive = async (product: Product) => {
    try {
      await apiRequest(`/owner/products/${product.id}`, {
        method: 'PUT',
        body: { toggle_active: 1 },
      });
      await load();
    } catch (err) {
      showAlert('Error', extractErrorMessage(err), 'error');
    }
  };

  const deleteProduct = (product: Product) => {
    showAlert('Delete Listing?', `Remove "${product.title}" from your inventory?`, 'warning', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: async () => {
          try {
            await apiRequest(`/owner/products/${product.id}`, { method: 'DELETE' });
            await load();
          } catch (err) {
            showAlert('Error', extractErrorMessage(err), 'error');
          }
        },
      },
    ]);
  };

  const activeCategory = categories.find((c) => c.id === categoryId);
  const subcategories = activeCategory?.subcategories || [];

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <LinearGradient colors={gradients.headerPurple} style={styles.headerBanner}>
        <View style={styles.rowBetween}>
          <View>
            <Text style={styles.mono}>INVENTORY</Text>
            <Text style={styles.title}>My Products</Text>
          </View>
          <TouchableOpacity
            disabled={!user?.can_list_products}
            onPress={openCreateModal}
            style={[styles.addChip, !user?.can_list_products && { opacity: 0.5 }]}
          >
            <Ionicons name="add" size={18} color={colors.violetPrimary} />
            <Text style={styles.addChipTxt}>Add Item</Text>
          </TouchableOpacity>
        </View>
      </LinearGradient>

      {!user?.can_list_products && (
        <View style={styles.gateBanner}>
          <Ionicons name="lock-closed-outline" size={16} color={colors.violetDark} />
          <Text style={styles.gateText}>
            Complete KYC approval and ₹999 onboarding fee to unlock adding new products.
          </Text>
        </View>
      )}

      <FlatList
        data={products}
        keyExtractor={(item) => String(item.id)}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={load} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 32 }}
        ListEmptyComponent={
          <EmptyState
            icon="cube-outline"
            title="No Listings Yet"
            subtitle="Add your cameras, suits, laptops, or vehicles to start receiving bookings."
          />
        }
        renderItem={({ item }) => {
          const thumb = resolveMediaUrl(item.images?.[0]?.file_path);
          const imageCount = item.images?.length ?? 0;
          const depositNum = Number(item.security_deposit || 0);
          const canToggle = ['active', 'inactive', 'approved'].includes(item.status);
          const isActive = item.status === 'active';

          return (
            <GlassCard style={styles.productCard}>
              <View style={styles.rowGap}>
                <View style={styles.thumbWrap}>
                  {thumb ? (
                    <Image source={{ uri: thumb }} style={styles.thumb} />
                  ) : (
                    <View style={styles.thumbPlaceholder}>
                      <Ionicons name="image-outline" size={24} color={colors.violetPrimary} />
                    </View>
                  )}
                  {imageCount > 1 && (
                    <View style={styles.imgCountBadge}>
                      <Ionicons name="images-outline" size={9} color={colors.white} />
                      <Text style={styles.imgCountTxt}>{imageCount}</Text>
                    </View>
                  )}
                </View>

                <View style={{ flex: 1 }}>
                  <View style={styles.rowBetween}>
                    <Text style={styles.prodTitle} numberOfLines={1}>
                      {item.title}
                    </Text>
                    <StatusBadge status={item.status} />
                  </View>

                  <View style={styles.priceRow}>
                    <Text style={styles.priceMain}>
                      ₹{item.price_per_day}
                      <Text style={styles.priceUnit}>/day</Text>
                    </Text>
                    {depositNum > 0 && (
                      <View style={styles.depositChip}>
                        <Ionicons name="shield-checkmark-outline" size={11} color={colors.violetPrimary} />
                        <Text style={styles.depositTxt}>Deposit ₹{item.security_deposit}</Text>
                      </View>
                    )}
                  </View>

                  <View style={styles.metaChipsRow}>
                    <View style={styles.metaChip}>
                      <Ionicons name="layers-outline" size={11} color={colors.textMuted} />
                      <Text style={styles.metaChipTxt}>Qty {item.quantity}</Text>
                    </View>
                    <View style={[styles.metaChip, { flexShrink: 1 }]}>
                      <Ionicons name="location-outline" size={11} color={colors.textMuted} />
                      <Text style={styles.metaChipTxt} numberOfLines={1}>
                        {item.city}
                      </Text>
                    </View>
                  </View>
                </View>
              </View>

              <View style={styles.cardDivider} />

              <View style={styles.actionsRow}>
                <TouchableOpacity
                  activeOpacity={0.85}
                  onPress={() => openEditModal(item)}
                  style={[styles.compactBtn, styles.compactBtnPrimary]}
                >
                  <LinearGradient
                    colors={[colors.violetLight, colors.violetDark]}
                    start={{ x: 0, y: 0 }}
                    end={{ x: 1, y: 0 }}
                    style={StyleSheet.absoluteFill}
                  />
                  <Ionicons name="create-outline" size={13} color={colors.white} />
                  <Text style={styles.compactBtnPrimaryTxt} numberOfLines={1}>
                    Edit
                  </Text>
                </TouchableOpacity>

                {canToggle && (
                  <TouchableOpacity
                    activeOpacity={0.85}
                    onPress={() => toggleActive(item)}
                    style={[
                      styles.compactBtn,
                      isActive ? styles.compactBtnPause : styles.compactBtnResume,
                    ]}
                  >
                    <Ionicons
                      name={isActive ? 'pause-circle-outline' : 'play-circle-outline'}
                      size={13}
                      color={isActive ? colors.navyMid : colors.violetPrimary}
                    />
                    <Text
                      style={[
                        styles.compactBtnToggleTxt,
                        { color: isActive ? colors.navyMid : colors.violetPrimary },
                      ]}
                      numberOfLines={1}
                    >
                      {isActive ? 'Pause' : 'Enable'}
                    </Text>
                  </TouchableOpacity>
                )}

                <TouchableOpacity
                  activeOpacity={0.85}
                  onPress={() => deleteProduct(item)}
                  style={[styles.compactBtn, styles.compactBtnDanger]}
                >
                  <Ionicons name="trash-outline" size={13} color={colors.rose} />
                  <Text style={styles.compactBtnDangerTxt} numberOfLines={1}>
                    Delete
                  </Text>
                </TouchableOpacity>
              </View>
            </GlassCard>
          );
        }}
      />

      <Modal visible={modalOpen} animationType="slide" transparent>
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <ScrollView keyboardShouldPersistTaps="handled">
              <View style={styles.rowBetween}>
                <Text style={styles.modalTitle}>
                  {editingProduct ? 'Edit Rental Listing' : 'New Rental Listing'}
                </Text>
                <TouchableOpacity onPress={() => setModalOpen(false)}>
                  <Ionicons name="close" size={24} color={colors.text} />
                </TouchableOpacity>
              </View>

              <Text style={styles.catLabel}>
                Category <Text style={{ color: colors.rose }}>*</Text>
              </Text>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 12 }}>
                {categories.map((c) => (
                  <TouchableOpacity
                    key={c.id}
                    onPress={() => {
                      setCategoryId(c.id);
                      setSubcategoryId(null);
                    }}
                    style={[styles.catChip, categoryId === c.id && styles.catChipActive]}
                  >
                    <Text style={[styles.catChipTxt, categoryId === c.id && { color: colors.white }]}>
                      {c.name}
                    </Text>
                  </TouchableOpacity>
                ))}
              </ScrollView>

              {subcategories.length > 0 && (
                <>
                  <Text style={styles.catLabel}>Subcategory (Optional)</Text>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 12 }}>
                    {subcategories.map((s) => (
                      <TouchableOpacity
                        key={s.id}
                        onPress={() => setSubcategoryId(subcategoryId === s.id ? null : s.id)}
                        style={[styles.catChip, subcategoryId === s.id && styles.catChipActive]}
                      >
                        <Text style={[styles.catChipTxt, subcategoryId === s.id && { color: colors.white }]}>
                          {s.name}
                        </Text>
                      </TouchableOpacity>
                    ))}
                  </ScrollView>
                </>
              )}

              <GlassInput
                label="Product Name"
                required
                value={title}
                error={errors.title}
                onChangeText={(t) => {
                  setTitle(t);
                  clearError('title');
                }}
              />
              <GlassInput
                label="Description"
                required
                value={description}
                error={errors.description}
                onChangeText={(t) => {
                  setDescription(t);
                  clearError('description');
                }}
                multiline
              />
              <GlassInput
                label="Specifications (Key: Value per line, Optional)"
                placeholder="e.g., Sensor: 33MP"
                value={specifications}
                onChangeText={setSpecifications}
                multiline
              />
              <GlassInput
                label="Daily Rental Price (₹)"
                required
                keyboardType="numeric"
                value={pricePerDay}
                error={errors.price_per_day}
                onChangeText={(t) => {
                  setPricePerDay(t);
                  clearError('price_per_day');
                }}
              />
              <GlassInput
                label="Hourly Price (₹, Optional)"
                keyboardType="numeric"
                value={pricePerHour}
                error={errors.price_per_hour}
                onChangeText={(t) => {
                  setPricePerHour(t);
                  clearError('price_per_hour');
                }}
              />
              <GlassInput
                label="Refundable Security Deposit (₹, Optional)"
                keyboardType="numeric"
                value={deposit}
                error={errors.security_deposit}
                onChangeText={(t) => {
                  setDeposit(t);
                  clearError('security_deposit');
                }}
              />
              <GlassInput
                label="Late Return Fee/Day (₹)"
                keyboardType="numeric"
                value={lateFee}
                error={errors.late_fee_per_day}
                onChangeText={(t) => {
                  setLateFee(t);
                  clearError('late_fee_per_day');
                }}
              />
              <GlassInput
                label="Quantity"
                required
                keyboardType="numeric"
                value={quantity}
                error={errors.quantity}
                onChangeText={(t) => {
                  setQuantity(t);
                  clearError('quantity');
                }}
              />
              <View style={{ flexDirection: 'row', gap: 10 }}>
                <View style={{ flex: 1 }}>
                  <GlassInput
                    label="Min Rental Hours"
                    required
                    keyboardType="numeric"
                    value={minHours}
                    error={errors.min_rental_hours}
                    onChangeText={(t) => {
                      setMinHours(t);
                      clearError('min_rental_hours');
                    }}
                  />
                </View>
                <View style={{ flex: 1 }}>
                  <GlassInput
                    label="Max Rental Days"
                    required
                    keyboardType="numeric"
                    value={maxDays}
                    error={errors.max_rental_days}
                    onChangeText={(t) => {
                      setMaxDays(t);
                      clearError('max_rental_days');
                    }}
                  />
                </View>
              </View>
              <GlassInput
                label="Pickup Street Address"
                required
                value={address}
                error={errors.location_address}
                onChangeText={(t) => {
                  setAddress(t);
                  clearError('location_address');
                }}
              />
              <GlassInput
                label="City"
                required
                value={city}
                error={errors.city}
                onChangeText={(t) => {
                  setCity(t);
                  clearError('city');
                }}
              />
              <GlassInput
                label="Pickup Instructions (Optional)"
                value={pickupInstr}
                onChangeText={setPickupInstr}
                multiline
              />
              <GlassInput
                label="Return Instructions (Optional)"
                value={returnInstr}
                onChangeText={setReturnInstr}
                multiline
              />

              {existingImages.length > 0 && (
                <View style={{ marginBottom: 10 }}>
                  <Text style={styles.catLabel}>Current Photos (Tap × to remove)</Text>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false}>
                    {existingImages.map((img) => {
                      const uri = resolveMediaUrl(img.file_path);
                      return (
                        <View key={img.id} style={styles.previewBox}>
                          {uri ? <Image source={{ uri }} style={styles.previewImg} /> : null}
                          <TouchableOpacity
                            onPress={() => markExistingImageRemoved(img.id)}
                            style={styles.removeImgBtn}
                          >
                            <Ionicons name="close" size={14} color={colors.white} />
                          </TouchableOpacity>
                        </View>
                      );
                    })}
                  </ScrollView>
                </View>
              )}

              {pickedImages.length > 0 && (
                <View style={{ marginBottom: 10 }}>
                  <Text style={styles.catLabel}>New Photos Ready to Upload</Text>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false}>
                    {pickedImages.map((img, idx) => (
                      <View key={`${img.uri}-${idx}`} style={styles.previewBox}>
                        <Image source={{ uri: img.uri }} style={styles.previewImg} />
                        <TouchableOpacity
                          onPress={() => removePickedImage(idx)}
                          style={styles.removeImgBtn}
                        >
                          <Ionicons name="close" size={14} color={colors.white} />
                        </TouchableOpacity>
                      </View>
                    ))}
                  </ScrollView>
                </View>
              )}

              <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
                <AuroraButton
                  variant="outline"
                  title="Camera"
                  icon="camera-outline"
                  onPress={takePhoto}
                  style={{ flex: 1 }}
                />
                <AuroraButton
                  variant="outline"
                  title={`Gallery (${pickedImages.length})`}
                  icon="images-outline"
                  onPress={pickPhotos}
                  style={{ flex: 1 }}
                />
              </View>
              <AuroraButton
                title={editingProduct ? 'Save Changes' : 'Submit for Admin Approval'}
                loading={saving}
                onPress={handleSave}
              />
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
    paddingBottom: 22,
    paddingHorizontal: 18,
    borderBottomLeftRadius: 26,
    borderBottomRightRadius: 26,
  },
  mono: { color: colors.violetSoftText, fontSize: 10, fontWeight: '700', letterSpacing: 1.5 },
  title: { color: colors.white, fontSize: 24, fontWeight: '800', marginTop: 4 },
  addChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    backgroundColor: colors.white,
    paddingHorizontal: 13,
    paddingVertical: 8,
    borderRadius: radius.pill,
  },
  addChipTxt: { color: colors.violetPrimary, fontSize: 12, fontWeight: '800' },
  gateBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginHorizontal: 16,
    marginTop: 12,
    padding: 10,
    borderRadius: 12,
    backgroundColor: colors.yellowSoft,
  },
  gateText: { color: colors.violetDark, fontSize: 12, flex: 1 },
  productCard: {
    padding: 14,
    borderRadius: 16,
  },
  rowGap: { flexDirection: 'row', gap: 12, alignItems: 'center' },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  thumbWrap: {
    width: 68,
    height: 68,
    borderRadius: 14,
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: colors.lavenderBorder,
    backgroundColor: colors.lavenderTint,
  },
  thumb: { width: '100%', height: '100%' },
  thumbPlaceholder: {
    width: '100%',
    height: '100%',
    backgroundColor: colors.lavenderTint,
    alignItems: 'center',
    justifyContent: 'center',
  },
  imgCountBadge: {
    position: 'absolute',
    right: 4,
    bottom: 4,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 2,
    backgroundColor: 'rgba(17, 24, 39, 0.72)',
    paddingHorizontal: 5,
    paddingVertical: 2,
    borderRadius: 6,
  },
  imgCountTxt: { color: colors.white, fontSize: 9, fontWeight: '700' },
  prodTitle: { color: colors.text, fontSize: 15, fontWeight: '800', flex: 1 },
  priceRow: {
    flexDirection: 'row',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: 8,
    marginTop: 4,
  },
  priceMain: { color: colors.violetPrimary, fontSize: 15, fontWeight: '800' },
  priceUnit: { color: colors.textMuted, fontSize: 11, fontWeight: '600' },
  depositChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 3,
    backgroundColor: colors.lavenderTint,
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: 6,
  },
  depositTxt: { color: colors.violetPrimary, fontSize: 10, fontWeight: '700' },
  metaChipsRow: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 6 },
  metaChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    backgroundColor: colors.surfaceMuted,
    paddingHorizontal: 7,
    paddingVertical: 3,
    borderRadius: 6,
  },
  metaChipTxt: { color: colors.textSecondary, fontSize: 11, fontWeight: '600' },
  cardDivider: {
    height: 1,
    backgroundColor: colors.border,
    opacity: 0.6,
    marginTop: 12,
    marginBottom: 10,
  },
  actionsRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  compactBtn: {
    flex: 1,
    flexBasis: 0,
    minWidth: 0,
    height: 32,
    borderRadius: radius.pill,
    overflow: 'hidden',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 5,
    paddingHorizontal: 10,
  },
  compactBtnPrimary: {
    backgroundColor: colors.violetPrimary,
    ...cardShadow,
  },
  compactBtnPrimaryTxt: {
    color: colors.white,
    fontSize: 11.5,
    fontWeight: '800',
    letterSpacing: 0.2,
  },
  compactBtnPause: {
    backgroundColor: colors.navySoftTint,
    borderWidth: 1.2,
    borderColor: colors.navyBorder,
  },
  compactBtnResume: {
    backgroundColor: colors.lavenderTint,
    borderWidth: 1.2,
    borderColor: colors.lavenderBorder,
  },
  compactBtnToggleTxt: {
    fontSize: 11.5,
    fontWeight: '800',
    letterSpacing: 0.2,
  },
  compactBtnDanger: {
    backgroundColor: '#FDECEF',
    borderWidth: 1.2,
    borderColor: colors.lavenderBorder,
  },
  compactBtnDangerTxt: {
    color: colors.rose,
    fontSize: 11.5,
    fontWeight: '800',
    letterSpacing: 0.2,
  },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(17, 24, 39, 0.55)', justifyContent: 'flex-end' },
  modalCard: {
    maxHeight: '88%',
    backgroundColor: colors.white,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    padding: 20,
    ...cardShadow,
  },
  modalTitle: { color: colors.text, fontSize: 18, fontWeight: '800', marginBottom: 12 },
  catLabel: { color: colors.textSecondary, fontSize: 12, fontWeight: '600', marginBottom: 6 },
  catChip: {
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surfaceMuted,
    marginRight: 8,
  },
  catChipActive: { backgroundColor: colors.violetPrimary, borderColor: colors.violetPrimary },
  catChipTxt: { color: colors.textSecondary, fontSize: 12, fontWeight: '700' },
  previewBox: {
    width: 72,
    height: 72,
    borderRadius: 12,
    marginRight: 10,
    overflow: 'hidden',
    backgroundColor: colors.surfaceMuted,
  },
  previewImg: { width: '100%', height: '100%' },
  removeImgBtn: {
    position: 'absolute',
    top: 4,
    right: 4,
    width: 22,
    height: 22,
    borderRadius: 11,
    backgroundColor: colors.rose,
    alignItems: 'center',
    justifyContent: 'center',
  },
});
