import React, { useCallback, useEffect, useState } from 'react';
import { FlatList, RefreshControl, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest } from '../../api/client';
import { EmptyState } from '../../components/UI';
import { cacheCategories, getCachedCategories } from '../../storage/offlineCache';
import { cardShadow, colors, gradients, radius } from '../../theme/tokens';
import { Category } from '../../types/models';
import { getCategoryIcon } from '../../utils/categoryIcon';

export const CategoriesScreen: React.FC<{ navigation: any }> = ({ navigation }) => {
  const [categories, setCategories] = useState<Category[]>([]);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const res = await apiRequest<{ categories: Category[] }>('/categories', { skipAuth: true });
      setCategories(res.categories || []);
      await cacheCategories(res.categories || []);
    } catch {
      setCategories(await getCachedCategories());
    } finally {
      setRefreshing(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <LinearGradient colors={gradients.headerPurple} style={styles.headerBanner}>
        <Text style={styles.mono}>CURATED VERTICALS</Text>
        <Text style={styles.title}>All Categories</Text>
      </LinearGradient>

      <FlatList
        data={categories}
        keyExtractor={(item) => String(item.id)}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={load} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 32 }}
        ListEmptyComponent={
          <EmptyState icon="grid-outline" title="No Categories" subtitle="Pull down to refresh." />
        }
        renderItem={({ item }) => (
          <TouchableOpacity
            activeOpacity={0.88}
            style={styles.cardRow}
            onPress={() => navigation.navigate('HomeTab', { categorySlug: item.slug })}
          >
            <View style={styles.iconCircle}>
              <Ionicons
                name={getCategoryIcon(item.slug, item.name)}
                size={22}
                color={colors.violetPrimary}
              />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.catName}>{item.name}</Text>
              <Text style={styles.catMeta}>
                {item.products_count ?? 0} active listings •{' '}
                {item.subcategories?.map((s) => s.name).slice(0, 3).join(', ') || 'All items'}
              </Text>
            </View>
            <View style={styles.arrowCircle}>
              <Ionicons name="chevron-forward" size={16} color={colors.violetPrimary} />
            </View>
          </TouchableOpacity>
        )}
      />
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
  cardRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    backgroundColor: colors.white,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 14,
    ...cardShadow,
  },
  iconCircle: {
    width: 48,
    height: 48,
    borderRadius: 15,
    backgroundColor: colors.lavenderTint,
    alignItems: 'center',
    justifyContent: 'center',
  },
  catName: { color: colors.text, fontSize: 15, fontWeight: '800' },
  catMeta: { color: colors.textMuted, fontSize: 12, marginTop: 3 },
  arrowCircle: {
    width: 30,
    height: 30,
    borderRadius: 15,
    backgroundColor: colors.surfaceMuted,
    alignItems: 'center',
    justifyContent: 'center',
  },
});
