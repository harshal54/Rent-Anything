import React from 'react';
import { ActivityIndicator, Image, StyleSheet, Text, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { StatusBar } from 'expo-status-bar';
import { colors, gradients } from '../../theme/tokens';

export const SplashScreen: React.FC = () => (
  <LinearGradient colors={gradients.heroSplash} style={styles.root}>
    <StatusBar style="light" />

    <Image source={require('../../../assets/brand-mobile.png')} style={styles.brandLogo} />

    <Text style={styles.brandMain}>Rent Anything</Text>
    <Text style={styles.brandAccent}>Rent Smart. Own Moments.</Text>
    <Text style={styles.tagline}>Smarter Choice. Greater Flexibility.</Text>

    <View style={styles.bottomLoader}>
      <ActivityIndicator size="small" color={colors.accentYellow} />
    </View>
  </LinearGradient>
);

const styles = StyleSheet.create({
  root: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 28,
  },
  brandLogo: {
    width: 112,
    height: 112,
    borderRadius: 26,
    marginBottom: 22,
  },
  brandMain: {
    color: colors.white,
    fontSize: 32,
    fontWeight: '800',
    fontStyle: 'italic',
    letterSpacing: 0.3,
  },
  brandAccent: {
    color: colors.accentYellow,
    fontSize: 18,
    fontWeight: '700',
    fontStyle: 'italic',
    marginTop: 4,
  },
  tagline: {
    color: 'rgba(255, 255, 255, 0.85)',
    fontSize: 13,
    marginTop: 10,
  },
  bottomLoader: {
    position: 'absolute',
    bottom: 56,
    alignItems: 'center',
  },
});
