import { Platform } from 'react-native'
import * as Notifications from 'expo-notifications'
import { apiClient } from './apiClient'

const CHANNEL_ID = 'default'

/**
 * Registers the native device push token (FCM on Android, APNs on iOS).
 * Uses getDevicePushTokenAsync — not the Expo push token.
 * Returns the token string, or null when push is unavailable.
 */
export async function registerDevicePushToken() {
  if (Platform.OS === 'web') return null

  const existing = await Notifications.getPermissionsAsync()
  let status = existing.status
  if (status !== 'granted') {
    const requested = await Notifications.requestPermissionsAsync()
    status = requested.status
  }
  if (status !== 'granted') return null

  if (Platform.OS === 'android') {
    await Notifications.setNotificationChannelAsync(CHANNEL_ID, {
      name: 'School notifications',
      importance: Notifications.AndroidImportance.DEFAULT,
    })
  }

  const device = await Notifications.getDevicePushTokenAsync()
  const token = typeof device?.data === 'string' ? device.data : ''
  if (!token) return null

  await apiClient.post('/efsc/device-tokens', {
    token,
    platform: Platform.OS,
  })

  return token
}

/** Revokes the native token registered for this session. Call while still authenticated. */
export async function revokeDevicePushToken(token) {
  if (!token) return
  await apiClient.delete('/efsc/device-tokens', { data: { token } })
}
