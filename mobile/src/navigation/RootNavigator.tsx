import React from 'react';
import { Platform } from 'react-native';
import { DefaultTheme, NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { Ionicons } from '@expo/vector-icons';
import { useAuth } from '../context/AuthContext';
import { colors } from '../theme/tokens';

import { SplashScreen } from '../screens/auth/SplashScreen';
import { LoginScreen } from '../screens/auth/LoginScreen';
import { SignupScreen } from '../screens/auth/SignupScreen';
import { VerifyOtpScreen } from '../screens/auth/VerifyOtpScreen';
import { ForgotPasswordScreen } from '../screens/auth/ForgotPasswordScreen';

import { BuyerHomeScreen } from '../screens/buyer/BuyerHomeScreen';
import { CategoriesScreen } from '../screens/buyer/CategoriesScreen';
import { ProductDetailsScreen } from '../screens/buyer/ProductDetailsScreen';
import { BuyerBookingsScreen } from '../screens/buyer/BuyerBookingsScreen';
import { BuyerProfileScreen } from '../screens/buyer/BuyerProfileScreen';

import { OwnerDashboardScreen } from '../screens/owner/OwnerDashboardScreen';
import { OwnerProductsScreen } from '../screens/owner/OwnerProductsScreen';
import { OwnerBookingsScreen } from '../screens/owner/OwnerBookingsScreen';
import { OwnerEarningsScreen } from '../screens/owner/OwnerEarningsScreen';
import { OwnerProfileScreen } from '../screens/owner/OwnerProfileScreen';

import { NotificationsScreen } from '../screens/shared/NotificationsScreen';

const AuthStack = createNativeStackNavigator();
const BuyerStack = createNativeStackNavigator();
const BuyerTab = createBottomTabNavigator();
const OwnerTab = createBottomTabNavigator();

const navTheme = {
  ...DefaultTheme,
  colors: {
    ...DefaultTheme.colors,
    primary: colors.violetPrimary,
    background: colors.bg,
    card: colors.white,
    border: colors.border,
  },
};

const tabBarStyle = {
  backgroundColor: colors.white,
  borderTopColor: colors.border,
  borderTopWidth: 1,
  height: 64,
  paddingBottom: 8,
  paddingTop: 6,
  ...Platform.select({
    ios: {
      shadowColor: '#000000',
      shadowOffset: { width: 0, height: -2 },
      shadowOpacity: 0.06,
      shadowRadius: 6,
    },
    android: { elevation: 8 },
  }),
};

const tabScreenOptions = {
  headerShown: false,
  tabBarStyle,
  tabBarActiveTintColor: colors.violetPrimary,
  tabBarInactiveTintColor: colors.textMuted,
  tabBarLabelStyle: { fontSize: 11, fontWeight: '700' as const },
};

function BuyerTabs() {
  return (
    <BuyerTab.Navigator
      screenOptions={({ route }) => ({
        ...tabScreenOptions,
        tabBarIcon: ({ color, focused, size }) => {
          const map: Record<string, [keyof typeof Ionicons.glyphMap, keyof typeof Ionicons.glyphMap]> = {
            HomeTab: ['home', 'home-outline'],
            CategoriesTab: ['grid', 'grid-outline'],
            BookingsTab: ['cart', 'cart-outline'],
            AlertsTab: ['notifications', 'notifications-outline'],
            ProfileTab: ['person', 'person-outline'],
          };
          const pair = map[route.name] || ['ellipse', 'ellipse-outline'];
          return <Ionicons name={focused ? pair[0] : pair[1]} size={size} color={color} />;
        },
      })}
    >
      <BuyerTab.Screen name="HomeTab" component={BuyerHomeScreen} options={{ title: 'Home' }} />
      <BuyerTab.Screen name="CategoriesTab" component={CategoriesScreen} options={{ title: 'Categories' }} />
      <BuyerTab.Screen name="BookingsTab" component={BuyerBookingsScreen} options={{ title: 'Bookings' }} />
      <BuyerTab.Screen name="AlertsTab" component={NotificationsScreen} options={{ title: 'Alerts' }} />
      <BuyerTab.Screen name="ProfileTab" component={BuyerProfileScreen} options={{ title: 'Profile' }} />
    </BuyerTab.Navigator>
  );
}

function BuyerNavigator() {
  return (
    <BuyerStack.Navigator screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.bg } }}>
      <BuyerStack.Screen name="BuyerTabs" component={BuyerTabs} />
      <BuyerStack.Screen name="ProductDetails" component={ProductDetailsScreen} />
    </BuyerStack.Navigator>
  );
}

function OwnerTabs() {
  return (
    <OwnerTab.Navigator
      screenOptions={({ route }) => ({
        ...tabScreenOptions,
        tabBarIcon: ({ color, focused, size }) => {
          const map: Record<string, [keyof typeof Ionicons.glyphMap, keyof typeof Ionicons.glyphMap]> = {
            OwnerDashboardTab: ['speedometer', 'speedometer-outline'],
            OwnerProductsTab: ['cube', 'cube-outline'],
            OwnerBookingsTab: ['receipt', 'receipt-outline'],
            OwnerEarningsTab: ['wallet', 'wallet-outline'],
            OwnerProfileTab: ['person', 'person-outline'],
          };
          const pair = map[route.name] || ['ellipse', 'ellipse-outline'];
          return <Ionicons name={focused ? pair[0] : pair[1]} size={size} color={color} />;
        },
      })}
    >
      <OwnerTab.Screen name="OwnerDashboardTab" component={OwnerDashboardScreen} options={{ title: 'Dashboard' }} />
      <OwnerTab.Screen name="OwnerProductsTab" component={OwnerProductsScreen} options={{ title: 'My Products' }} />
      <OwnerTab.Screen name="OwnerBookingsTab" component={OwnerBookingsScreen} options={{ title: 'Bookings' }} />
      <OwnerTab.Screen name="OwnerEarningsTab" component={OwnerEarningsScreen} options={{ title: 'Earnings' }} />
      <OwnerTab.Screen name="OwnerProfileTab" component={OwnerProfileScreen} options={{ title: 'Profile' }} />
    </OwnerTab.Navigator>
  );
}

export const RootNavigator: React.FC = () => {
  const { user, booting } = useAuth();

  if (booting) {
    return <SplashScreen />;
  }

  return (
    <NavigationContainer theme={navTheme}>
      {!user ? (
        <AuthStack.Navigator screenOptions={{ headerShown: false }}>
          <AuthStack.Screen name="Login" component={LoginScreen} />
          <AuthStack.Screen name="Signup" component={SignupScreen} />
          <AuthStack.Screen name="VerifyOtp" component={VerifyOtpScreen} />
          <AuthStack.Screen name="ForgotPassword" component={ForgotPasswordScreen} />
        </AuthStack.Navigator>
      ) : user.active_role === 'owner' ? (
        <OwnerTabs />
      ) : (
        <BuyerNavigator />
      )}
    </NavigationContainer>
  );
};
