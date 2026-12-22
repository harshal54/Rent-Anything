import React, { useCallback, useEffect, useState } from 'react';
import {
  FlatList,
  Image,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import * as Location from 'expo-location';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest } from '../../api/client';
import { EmptyState } from '../../components/UI';
import { resolveMediaUrl } from '../../config/env';
import { useAppAlert } from '../../context/AlertContext';
import { useAuth } from '../../context/AuthContext';
import {
  cacheCategories,
  cacheProducts,
  getCachedCategories,
  getCachedProducts,
} from '../../storage/offlineCache';
import { cardShadow, colors, gradients, radius } from '../../theme/tokens';
import { Category, Product } from '../../types/models';
import { getCategoryIcon } from '../../utils/categoryIcon';

export const BuyerHomeScreen: React.FC<{ navigation: any; route?: any }> = ({
  navigation,
  route,
}) => {
  const { user, offline, setOffline } = useAuth();
  const { showAlert } = useAppAlert();
  const [query, setQuery] = useState('');
  const [city, setCity] = useState('');
  const [selectedCategory, setSelectedCategory] = useState<string>(route?.params?.categorySlug || '');
  const [sort, setSort] = useState<'newest' | 'price_asc' | 'price_desc'>('newest');
  const [categories, setCategories] = useState<Category[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [favorites, setFavorites] = useState<Record<number, boolean>>({});
  const [refreshing, setRefreshing] = useState(false);

  useEffect(() => {
    if (route?.params?.categorySlug !== undefined) {
      setSelectedCategory(route?.params?.categorySlug);
    }
  }, [route?.params?.categorySlug]);

  const loadCatalog = useCallback(async () => {
    setRefreshing(true);
    try {
      const qs = new URLSearchParams();
      if (query.trim()) qs.append('q', query.trim());
      if (city.trim()) qs.append('city', city.trim());
      if (selectedCategory) qs.append('category', selectedCategory);
      qs.append('sort', sort);

      const [catRes, prodRes] = await Promise.all([
        apiRequest<{ categories: Category[] }>('/categories', { skipAuth: true }),
        apiRequest<{ data: Product[] }>(`/products?${qs.toString()}`, { skipAuth: true }),
      ]);

      setCategories(catRes.categories || []);
      setProducts(prodRes.data || []);
      setOffline(false);
      await cacheCategories(catRes.categories || []);
      await cacheProducts(prodRes.data || []);
    } catch {
      setOffline(true);
      const [cachedCats, cachedProds] = await Promise.all([
        getCachedCategories(),
        getCachedProducts(),
      ]);
      setCategories(cachedCats);
      setProducts(cachedProds);
    } finally {
      setRefreshing(false);
    }
  }, [query, city, selectedCategory, sort, setOffline]);

  useEffect(() => {
    loadCatalog();
  }, [loadCatalog]);

  const handleNearbyGps = async () => {
    try {
      const { status } = await Location.requestForegroundPermissionsAsync();
      if (status !== 'granted') {
        showAlert('Permission Needed', 'Allow location access to detect your nearby city.', 'warning');
        return;
      }
      const pos = await Location.getCurrentPositionAsync({});
      const rev = await Location.reverseGeocodeAsync(pos.coords);
      const detectedCity = rev?.[0]?.city || rev?.[0]?.subregion || '';
      if (detectedCity) {
        setCity(detectedCity);
      } else {
        showAlert('Location Found', 'Could not resolve city name from GPS.', 'info');
      }
    } catch {
      showAlert('Location Error', 'Could not read GPS location.', 'error');
    }
  };

  const toggleFav = (id: number) => {
    setFavorites((prev) => ({ ...prev, [id]: !prev[id] }));
  };

  const renderHeader = () => (
    <View>
      <LinearGradient colors={gradients.headerPurple} style={styles.heroHeader}>
        <View style={styles.topActionRow}>
          <TouchableOpacity onPress={handleNearbyGps} style={styles.locationChip}>
            <Ionicons name="location" size={14} color={colors.white} />
            <Text style={styles.locationChipTxt}>{city || 'Nearby City'}</Text>
            <Ionicons name="chevron-down" size={13} color={colors.white} />
          </TouchableOpacity>

          <View style={styles.headerRightIcons}>
            <TouchableOpacity
              onPress={() => navigation.navigate('AlertsTab')}
              style={styles.bellBtn}
            >
              <Ionicons name="notifications-outline" size={20} color={colors.white} />
              <View style={styles.notifDot} />
            </TouchableOpacity>
            <TouchableOpacity
              onPress={() => navigation.navigate('ProfileTab')}
              style={styles.avatarCircle}
            >
              {resolveMediaUrl(user?.avatar_path) ? (
                <Image
                  source={{ uri: resolveMediaUrl(user?.avatar_path)! }}
                  style={{ width: 36, height: 36, borderRadius: 18 }}
                />
              ) : (
                <Text style={styles.avatarInitial}>
                  {(user?.name || 'R').slice(0, 1).toUpperCase()}
                </Text>
              )}
            </TouchableOpacity>
          </View>
        </View>

        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 14 }}>
          <Image
            source={require('../../../assets/brand-mobile.png')}
            style={{ width: 44, height: 44, borderRadius: 12 }}
          />
          <View>
            <Text style={[styles.heroTitle, { marginTop: 0 }]}>Rent Anything</Text>
            <Text style={[styles.heroTagline, { marginBottom: 0 }]}>Discover. Rent. Live Smart.</Text>
          </View>
        </View>
        <View style={{ height: 14 }} />

        <View style={styles.searchPill}>
          <Ionicons name="search" size={18} color={colors.violetPrimary} />
          <TextInput
            value={query}
            onChangeText={setQuery}
            onSubmitEditing={loadCatalog}
            placeholder="Search cameras, laptops, suits..."
            placeholderTextColor={colors.textDim}
            style={styles.searchInput}
          />
          {query ? (
            <TouchableOpacity onPress={() => setQuery('')}>
              <Ionicons name="close-circle" size={18} color={colors.textDim} />
            </TouchableOpacity>
          ) : null}
          <TouchableOpacity
            onPress={() =>
              setSort((prev) =>
                prev === 'newest' ? 'price_asc' : prev === 'price_asc' ? 'price_desc' : 'newest'
              )
            }
            style={styles.filterBtn}
          >
            <Ionicons name="options-outline" size={18} color={colors.violetPrimary} />
          </TouchableOpacity>
        </View>
      </LinearGradient>

      {offline && (
        <View style={styles.offlineBanner}>
          <Ionicons name="cloud-offline-outline" size={15} color={colors.violetDark} />
          <Text style={styles.offlineText}>
            Offline mode — showing cached listings. Bookings paused until online.
          </Text>
        </View>
      )}

      {/* Quick Category Icon Bubbles */}
      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        contentContainerStyle={styles.bubblesRow}
      >
        <TouchableOpacity
          onPress={() => setSelectedCategory('')}
          style={styles.bubbleItem}
        >
          <View style={[styles.bubbleCircle, !selectedCategory && styles.bubbleCircleActive]}>
            <Ionicons
              name="sparkles-outline"
              size={22}
              color={!selectedCategory ? colors.white : colors.violetPrimary}
            />
          </View>
          <Text style={[styles.bubbleLabel, !selectedCategory && styles.bubbleLabelActive]}>All</Text>
        </TouchableOpacity>

        {categories.map((cat) => {
          const active = selectedCategory === cat.slug;
          const iconName = getCategoryIcon(cat.slug, cat.name);
          return (
            <TouchableOpacity
              key={cat.id}
              onPress={() => setSelectedCategory(active ? '' : cat.slug)}
              style={styles.bubbleItem}
            >
              <View style={[styles.bubbleCircle, active && styles.bubbleCircleActive]}>
                <Ionicons
                  name={iconName}
                  size={22}
                  color={active ? colors.white : colors.violetPrimary}
                />
              </View>
              <Text style={[styles.bubbleLabel, active && styles.bubbleLabelActive]} numberOfLines={1}>
                {cat.name.split(' ')[0]}
              </Text>
            </TouchableOpacity>
          );
        })}
      </ScrollView>

      {/* Popular Categories */}
      <View style={styles.sectionHeaderRow}>
        <Text style={styles.sectionHeading}>Popular Categories</Text>
        <TouchableOpacity onPress={() => navigation.navigate('CategoriesTab')}>
          <Text style={styles.seeAllText}>See All ›</Text>
        </TouchableOpacity>
      </View>

      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        contentContainerStyle={styles.popCatsScroll}
      >
        {categories.slice(0, 5).map((cat, index) => (
          <TouchableOpacity
            key={cat.id}
            activeOpacity={0.85}
            onPress={() => setSelectedCategory(cat.slug)}
            style={styles.popCatCard}
          >
            {index === 1 && (
              <View style={styles.hotBadge}>
                <Text style={styles.hotBadgeTxt}>Hot</Text>
              </View>
            )}
            <View style={styles.popCatIconBox}>
              <Ionicons
                name={getCategoryIcon(cat.slug, cat.name)}
                size={26}
                color={colors.violetPrimary}
              />
            </View>
            <Text style={styles.popCatTitle} numberOfLines={1}>
              {cat.name}
            </Text>
            <Text style={styles.popCatSub}>
              {cat.products_count ?? 0} {(cat.products_count ?? 0) === 1 ? 'listing' : 'listings'}
            </Text>
          </TouchableOpacity>
        ))}
      </ScrollView>

      {/* Rent Smart, Live Better Promo Banner */}
      <LinearGradient
        colors={gradients.promoBanner}
        start={{ x: 0, y: 0 }}
        end={{ x: 1, y: 1 }}
        style={styles.promoBanner}
      >
        <View style={{ flex: 1 }}>
          <Text style={styles.promoTitle}>Rent Smart, Live Better</Text>
          <Text style={styles.promoSub}>
            Flexible hourly & daily rentals with zero security deposit & instant checkout.
          </Text>
          <TouchableOpacity
            onPress={() => navigation.navigate('CategoriesTab')}
            style={styles.promoBtn}
          >
            <Text style={styles.promoBtnTxt}>Explore →</Text>
          </TouchableOpacity>
        </View>
        <View style={styles.promoIllustration}>
          <Ionicons name="cube" size={44} color={colors.white} />
        </View>
      </LinearGradient>

      <View style={styles.sectionHeaderRow}>
        <Text style={styles.sectionHeading}>
          {selectedCategory ? 'Filtered Rentals' : 'Featured Rentals'}
        </Text>
        <Text style={styles.sortHint}>
          {sort === 'newest' ? 'Newest' : sort === 'price_asc' ? 'Price: Low-High' : 'Price: High-Low'}
        </Text>
      </View>
    </View>
  );

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <FlatList
        data={products}
        numColumns={2}
        columnWrapperStyle={styles.gridRow}
        keyExtractor={(item) => String(item.id)}
        ListHeaderComponent={renderHeader}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={loadCatalog} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ paddingBottom: 34 }}
        ListEmptyComponent={
          <View style={{ paddingHorizontal: 16 }}>
            <EmptyState
              icon="search-outline"
              title="No Rentals Found"
              subtitle="Try adjusting your category filter, keyword, or city."
            />
          </View>
        }
        renderItem={({ item }) => {
          const thumb = resolveMediaUrl(item.images?.[0]?.file_path);
          const isFav = Boolean(favorites[item.id]);
          return (
            <TouchableOpacity
              activeOpacity={0.9}
              style={styles.gridCard}
              onPress={() => navigation.navigate('ProductDetails', { slug: item.slug, product: item })}
            >
              <View style={styles.gridImageBox}>
                {thumb ? (
                  <Image source={{ uri: thumb }} style={styles.gridImage} resizeMode="cover" />
                ) : (
                  <Ionicons name="cube-outline" size={38} color={colors.violetBright} />
                )}
                <TouchableOpacity
                  onPress={() => toggleFav(item.id)}
                  style={styles.heartBtn}
                >
                  <Ionicons
                    name={isFav ? 'heart' : 'heart-outline'}
                    size={16}
                    color={isFav ? colors.rose : colors.textSecondary}
                  />
                </TouchableOpacity>
              </View>

              <View style={styles.gridBody}>
                <Text style={styles.gridTitle} numberOfLines={1}>
                  {item.title}
                </Text>
                <Text style={styles.gridPriceLine} numberOfLines={1}>
                  <Text style={styles.rentHighlight}>Rent </Text>
                  <Text style={styles.gridPriceVal}>
                    from ₹{Number(item.price_per_day).toFixed(0)}/day
                  </Text>
                </Text>
                <View style={styles.ratingRow}>
                  <Ionicons name="star" size={13} color={colors.amber} />
                  <Text style={styles.ratingTxt}>
                    {Number(item.avg_rating || 4.8).toFixed(1)} ({item.total_reviews || 0})
                  </Text>
                  <Text style={styles.cityTag}>• {item.city}</Text>
                </View>
              </View>
            </TouchableOpacity>
          );
        }}
      />
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.bg },
  heroHeader: {
    paddingTop: 50,
    paddingHorizontal: 18,
    paddingBottom: 22,
    borderBottomLeftRadius: 28,
    borderBottomRightRadius: 28,
  },
  topActionRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  locationChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    backgroundColor: 'rgba(255,255,255,0.16)',
    paddingHorizontal: 11,
    paddingVertical: 6,
    borderRadius: radius.pill,
  },
  locationChipTxt: { color: colors.white, fontSize: 12, fontWeight: '700' },
  headerRightIcons: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  bellBtn: {
    width: 36,
    height: 36,
    borderRadius: 18,
    backgroundColor: 'rgba(255,255,255,0.16)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  notifDot: {
    position: 'absolute',
    top: 8,
    right: 9,
    width: 7,
    height: 7,
    borderRadius: 4,
    backgroundColor: colors.coral,
  },
  avatarCircle: {
    width: 36,
    height: 36,
    borderRadius: 18,
    backgroundColor: colors.white,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarInitial: { color: colors.violetPrimary, fontWeight: '800', fontSize: 15 },
  heroTitle: { color: colors.white, fontSize: 27, fontWeight: '800', marginTop: 14 },
  heroTagline: { color: colors.violetSoftText, fontSize: 13, marginTop: 2, marginBottom: 16 },
  searchPill: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.white,
    borderRadius: radius.pill,
    paddingHorizontal: 14,
    paddingVertical: 4,
    gap: 8,
    ...cardShadow,
  },
  searchInput: { flex: 1, color: colors.text, fontSize: 14, paddingVertical: 10 },
  filterBtn: {
    width: 34,
    height: 34,
    borderRadius: 17,
    backgroundColor: colors.lavenderTint,
    alignItems: 'center',
    justifyContent: 'center',
  },
  offlineBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: colors.yellowSoft,
    marginHorizontal: 16,
    marginTop: 12,
    padding: 10,
    borderRadius: 12,
  },
  offlineText: { color: colors.violetDark, fontSize: 12, flex: 1 },
  bubblesRow: { paddingHorizontal: 16, paddingTop: 16, gap: 14 },
  bubbleItem: { alignItems: 'center', width: 64 },
  bubbleCircle: {
    width: 52,
    height: 52,
    borderRadius: 26,
    backgroundColor: colors.lavenderTint,
    borderWidth: 1,
    borderColor: colors.lavenderBorder,
    alignItems: 'center',
    justifyContent: 'center',
  },
  bubbleCircleActive: {
    backgroundColor: colors.violetPrimary,
    borderColor: colors.violetPrimary,
  },
  bubbleLabel: { color: colors.textSecondary, fontSize: 11, fontWeight: '600', marginTop: 6 },
  bubbleLabelActive: { color: colors.violetPrimary, fontWeight: '800' },
  sectionHeaderRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingHorizontal: 16,
    marginTop: 18,
    marginBottom: 10,
  },
  sectionHeading: { color: colors.text, fontSize: 17, fontWeight: '800' },
  seeAllText: { color: colors.violetPrimary, fontSize: 13, fontWeight: '700' },
  sortHint: { color: colors.textMuted, fontSize: 12, fontWeight: '600' },
  popCatsScroll: { paddingHorizontal: 16, gap: 10 },
  popCatCard: {
    width: 116,
    backgroundColor: colors.white,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 10,
    alignItems: 'center',
    ...cardShadow,
  },
  hotBadge: {
    position: 'absolute',
    top: 6,
    right: 6,
    backgroundColor: colors.coral,
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: radius.pill,
    zIndex: 2,
  },
  hotBadgeTxt: { color: colors.white, fontSize: 9, fontWeight: '800' },
  popCatIconBox: {
    width: 56,
    height: 50,
    borderRadius: 12,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 8,
  },
  popCatTitle: { color: colors.text, fontSize: 12, fontWeight: '700' },
  popCatSub: { color: colors.textMuted, fontSize: 10, marginTop: 2 },
  promoBanner: {
    marginHorizontal: 16,
    marginTop: 16,
    borderRadius: 20,
    padding: 18,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    ...cardShadow,
  },
  promoTitle: { color: colors.white, fontSize: 18, fontWeight: '800' },
  promoSub: { color: colors.violetSoftText, fontSize: 12, marginTop: 4, lineHeight: 17 },
  promoBtn: {
    alignSelf: 'flex-start',
    backgroundColor: colors.navyDeep,
    borderWidth: 1,
    borderColor: 'rgba(232, 165, 184, 0.45)',
    paddingHorizontal: 14,
    paddingVertical: 8,
    borderRadius: radius.pill,
    marginTop: 12,
  },
  promoBtnTxt: { color: colors.white, fontSize: 12, fontWeight: '700' },
  promoIllustration: {
    width: 68,
    height: 68,
    borderRadius: 20,
    backgroundColor: 'rgba(255,255,255,0.16)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  gridRow: { paddingHorizontal: 16, justifyContent: 'space-between', marginBottom: 12 },
  gridCard: {
    width: '48.3%',
    backgroundColor: colors.white,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    overflow: 'hidden',
    ...cardShadow,
  },
  gridImageBox: {
    width: '100%',
    height: 132,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
    justifyContent: 'center',
  },
  gridImage: { width: '100%', height: '100%' },
  heartBtn: {
    position: 'absolute',
    top: 8,
    right: 8,
    width: 30,
    height: 30,
    borderRadius: 15,
    backgroundColor: colors.white,
    alignItems: 'center',
    justifyContent: 'center',
    ...cardShadow,
  },
  gridBody: { padding: 10 },
  gridTitle: { color: colors.text, fontSize: 14, fontWeight: '800' },
  gridPriceLine: { fontSize: 12, marginTop: 3 },
  rentHighlight: { color: colors.coral, fontWeight: '800' },
  gridPriceVal: { color: colors.textSecondary, fontWeight: '600' },
  ratingRow: { flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 6 },
  ratingTxt: { color: colors.text, fontSize: 11, fontWeight: '700' },
  cityTag: { color: colors.textDim, fontSize: 10, flex: 1 },
});
