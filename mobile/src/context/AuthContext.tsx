import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { Platform } from 'react-native';
import * as LocalAuthentication from 'expo-local-authentication';
import * as Notifications from 'expo-notifications';
import { apiRequest, ApiError } from '../api/client';
import {
  clearAuthToken,
  getAuthToken,
  getBiometricPreference,
  saveAuthToken,
  setBiometricPreference,
} from '../storage/secureStorage';
import { ActiveRole, User } from '../types/models';

interface RegisterPayload {
  name: string;
  email: string;
  mobile: string;
  password: string;
  password_confirmation: string;
  role: ActiveRole;
}

interface AuthContextValue {
  user: User | null;
  booting: boolean;
  offline: boolean;
  biometricEnabled: boolean;
  setOffline: (val: boolean) => void;
  login: (email: string, password: string) => Promise<{ otpRequired?: boolean; email?: string }>;
  register: (payload: RegisterPayload) => Promise<{ email: string }>;
  verifyOtp: (email: string, otp: string) => Promise<void>;
  resendOtp: (email: string) => Promise<void>;
  logout: () => Promise<void>;
  refreshUser: () => Promise<void>;
  becomeOwner: (businessName?: string) => Promise<void>;
  switchRole: (role: ActiveRole) => Promise<void>;
  toggleBiometric: (enable: boolean) => Promise<boolean>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

async function registerPushDeviceIfPossible(): Promise<void> {
  try {
    const perms = await Notifications.getPermissionsAsync();
    let status = perms.status;
    if (status !== 'granted') {
      const requested = await Notifications.requestPermissionsAsync();
      status = requested.status;
    }
    if (status !== 'granted') return;

    const devicePush = await Notifications.getDevicePushTokenAsync();
    if (devicePush?.data) {
      await apiRequest('/devices', {
        method: 'POST',
        body: {
          platform: Platform.OS === 'ios' ? 'ios' : 'android',
          push_token: String(devicePush.data),
          device_name: `${Platform.OS}-${Platform.Version}`,
        },
      });
    }
  } catch {
    // Simulator or unconfigured FCM/APNs does not block login
  }
}

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [user, setUser] = useState<User | null>(null);
  const [booting, setBooting] = useState(true);
  const [offline, setOffline] = useState(false);
  const [biometricEnabled, setBiometricEnabled] = useState(false);

  const refreshUser = useCallback(async () => {
    try {
      const data = await apiRequest<{ user: User }>('/user');
      setUser(data.user);
      setOffline(false);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        await clearAuthToken();
        setUser(null);
      } else {
        setOffline(true);
      }
    }
  }, []);

  useEffect(() => {
    (async () => {
      try {
        const bioPref = await getBiometricPreference();
        setBiometricEnabled(bioPref);

        const token = await getAuthToken();
        if (token) {
          if (bioPref) {
            const hasHardware = await LocalAuthentication.hasHardwareAsync();
            const enrolled = await LocalAuthentication.isEnrolledAsync();
            if (hasHardware && enrolled) {
              const auth = await LocalAuthentication.authenticateAsync({
                promptMessage: 'Unlock RentAnything',
              });
              if (!auth.success) {
                setBooting(false);
                return;
              }
            }
          }
          await refreshUser();
        }
      } finally {
        setBooting(false);
      }
    })();
  }, [refreshUser]);

  const login = async (email: string, password: string) => {
    try {
      const res = await apiRequest<{ token: string; user: User }>('/login', {
        method: 'POST',
        skipAuth: true,
        body: {
          email: email.trim(),
          password,
          platform: Platform.OS,
          device_name: `rn-${Platform.OS}`,
        },
      });
      await saveAuthToken(res.token);
      setUser(res.user);
      setOffline(false);
      registerPushDeviceIfPossible();
      return {};
    } catch (err) {
      if (err instanceof ApiError && err.status === 403 && (err.payload as any)?.otp_required) {
        return { otpRequired: true, email: (err.payload as any).email || email.trim() };
      }
      throw err;
    }
  };

  const register = async (payload: RegisterPayload) => {
    const res = await apiRequest<{ email: string; otp_required: boolean }>('/register', {
      method: 'POST',
      skipAuth: true,
      body: payload,
    });
    return { email: res.email || payload.email };
  };

  const verifyOtp = async (email: string, otp: string) => {
    const res = await apiRequest<{ token: string; user: User }>('/email/verify-otp', {
      method: 'POST',
      skipAuth: true,
      body: {
        email: email.trim(),
        otp: otp.trim(),
        device_name: `rn-${Platform.OS}`,
      },
    });
    await saveAuthToken(res.token);
    setUser(res.user);
    setOffline(false);
    registerPushDeviceIfPossible();
  };

  const resendOtp = async (email: string) => {
    await apiRequest('/email/resend-otp', {
      method: 'POST',
      skipAuth: true,
      body: { email: email.trim() },
    });
  };

  const logout = async () => {
    try {
      await apiRequest('/logout', { method: 'POST' });
    } catch {
      // Ignore network errors during logout
    }
    await clearAuthToken();
    setUser(null);
  };

  const becomeOwner = async (businessName?: string) => {
    const res = await apiRequest<{ user: User }>('/become-owner', {
      method: 'POST',
      body: { business_name: businessName || undefined },
    });
    setUser(res.user);
  };

  const switchRole = async (role: ActiveRole) => {
    const res = await apiRequest<{ user: User }>('/switch-role', {
      method: 'POST',
      body: { role },
    });
    setUser(res.user);
  };

  const toggleBiometric = async (enable: boolean): Promise<boolean> => {
    if (enable) {
      const hasHardware = await LocalAuthentication.hasHardwareAsync();
      const enrolled = await LocalAuthentication.isEnrolledAsync();
      if (!hasHardware || !enrolled) {
        return false;
      }
    }
    await setBiometricPreference(enable);
    setBiometricEnabled(enable);
    return true;
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        booting,
        offline,
        biometricEnabled,
        setOffline,
        login,
        register,
        verifyOtp,
        resendOtp,
        logout,
        refreshUser,
        becomeOwner,
        switchRole,
        toggleBiometric,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
};

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
