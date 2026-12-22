import React, { useCallback, useEffect, useState } from 'react';
import { FlatList, RefreshControl, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { apiRequest, extractErrorMessage } from '../../api/client';
import { EmptyState, GlassCard } from '../../components/UI';
import { useAppAlert } from '../../context/AlertContext';
import { colors, gradients, radius } from '../../theme/tokens';
import { NotificationItem } from '../../types/models';

export const NotificationsScreen: React.FC = () => {
  const { showAlert } = useAppAlert();
  const [items, setItems] = useState<NotificationItem[]>([]);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const res = await apiRequest<{ data: NotificationItem[] }>('/notifications');
      setItems(res.data || []);
    } catch (err) {
      showAlert('Notifications Error', extractErrorMessage(err), 'error');
    } finally {
      setRefreshing(false);
    }
  }, [showAlert]);

  useEffect(() => {
    load();
  }, [load]);

  const markAllRead = async () => {
    try {
      await apiRequest('/notifications/read', { method: 'POST' });
      await load();
    } catch (err) {
      showAlert('Error', extractErrorMessage(err), 'error');
    }
  };

  return (
    <View style={styles.root}>
      <StatusBar style="light" />
      <LinearGradient colors={gradients.headerPurple} style={styles.headerBanner}>
        <View style={styles.rowBetween}>
          <View>
            <Text style={styles.mono}>REAL-TIME ALERTS</Text>
            <Text style={styles.title}>Notifications</Text>
          </View>
          <TouchableOpacity onPress={markAllRead} style={styles.readBtn}>
            <Ionicons name="checkmark-done-outline" size={16} color={colors.white} />
            <Text style={styles.readBtnText}>Mark Read</Text>
          </TouchableOpacity>
        </View>
      </LinearGradient>

      <FlatList
        data={items}
        keyExtractor={(item) => item.id}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={load} tintColor={colors.violetPrimary} />
        }
        contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 32 }}
        ListEmptyComponent={
          <EmptyState
            icon="notifications-off-outline"
            title="All Caught Up"
            subtitle="Booking confirmations, return reminders, and payout alerts appear here."
          />
        }
        renderItem={({ item }) => {
          const unread = !item.read_at;
          return (
            <GlassCard style={unread ? { borderColor: colors.violetBright, backgroundColor: '#FAFBFC' } : undefined}>
              <View style={styles.rowBetween}>
                <Text style={styles.notifTitle}>{item.data?.title || 'Marketplace Alert'}</Text>
                {unread && <View style={styles.unreadDot} />}
              </View>
              <Text style={styles.notifBody}>{item.data?.message || 'Status updated.'}</Text>
              <Text style={styles.notifDate}>{new Date(item.created_at).toLocaleString()}</Text>
            </GlassCard>
          );
        }}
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
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  mono: { color: colors.violetSoftText, fontSize: 10, fontWeight: '700', letterSpacing: 1.5 },
  title: { color: colors.white, fontSize: 24, fontWeight: '800', marginTop: 4 },
  readBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    paddingHorizontal: 12,
    paddingVertical: 7,
    borderRadius: radius.pill,
    backgroundColor: 'rgba(255,255,255,0.18)',
  },
  readBtnText: { color: colors.white, fontSize: 12, fontWeight: '700' },
  notifTitle: { color: colors.text, fontSize: 15, fontWeight: '800', flex: 1 },
  unreadDot: { width: 8, height: 8, borderRadius: 4, backgroundColor: colors.violetPrimary },
  notifBody: { color: colors.textSecondary, fontSize: 13, marginTop: 4, lineHeight: 19 },
  notifDate: { color: colors.textDim, fontSize: 11, marginTop: 8 },
});
