import { Platform } from 'react-native';

const DEFAULT_HOST =
  Platform.OS === 'android'
    ? 'http://10.0.2.2:8001'
    : 'http://127.0.0.1:8001';

export const BASE_ORIGIN = process.env.EXPO_PUBLIC_BASE_URL || DEFAULT_HOST;
export const API_BASE_URL = process.env.EXPO_PUBLIC_API_URL || `${BASE_ORIGIN}/api`;

export function resolveMediaUrl(filePath?: string | null): string | null {
  if (!filePath) return null;
  if (filePath.startsWith('http://') || filePath.startsWith('https://')) {
    return filePath;
  }
  const clean = filePath.replace(/^\/+/, '');
  return `${BASE_ORIGIN}/storage/${clean}`;
}
