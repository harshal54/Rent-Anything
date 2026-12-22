import * as WebBrowser from 'expo-web-browser';
import { apiRequest } from '../api/client';

export async function launchRazorpayCheckout(
  checkoutUrl: string,
  orderId: string
): Promise<{ paid: boolean; status: string }> {
  await WebBrowser.openAuthSessionAsync(checkoutUrl, 'rentanything://payment/result');

  // Always verify authoritative payment status from Laravel backend
  const statusRes = await apiRequest<{ status: string; is_paid?: boolean }>(
    `/payments/${encodeURIComponent(orderId)}/status`
  );

  return {
    paid: Boolean(statusRes.is_paid || statusRes.status === 'captured' || statusRes.status === 'paid'),
    status: statusRes.status,
  };
}
