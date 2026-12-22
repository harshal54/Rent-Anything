import AsyncStorage from '@react-native-async-storage/async-storage';
import { Category, Product } from '../types/models';

const CACHE_CATEGORIES_KEY = 'cache_categories_v1';
const CACHE_PRODUCTS_KEY = 'cache_products_v1';

export async function cacheCategories(categories: Category[]): Promise<void> {
  await AsyncStorage.setItem(CACHE_CATEGORIES_KEY, JSON.stringify({ data: categories, ts: Date.now() }));
}

export async function getCachedCategories(): Promise<Category[]> {
  const raw = await AsyncStorage.getItem(CACHE_CATEGORIES_KEY);
  if (!raw) return [];
  try {
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed.data) ? parsed.data : [];
  } catch {
    return [];
  }
}

export async function cacheProducts(products: Product[]): Promise<void> {
  await AsyncStorage.setItem(CACHE_PRODUCTS_KEY, JSON.stringify({ data: products, ts: Date.now() }));
}

export async function getCachedProducts(): Promise<Product[]> {
  const raw = await AsyncStorage.getItem(CACHE_PRODUCTS_KEY);
  if (!raw) return [];
  try {
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed.data) ? parsed.data : [];
  } catch {
    return [];
  }
}
