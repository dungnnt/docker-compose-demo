import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import authService from '@/services/authService'

export const useAuthStore = defineStore('auth', () => {
  // State
  const user = ref(null)
  const accessToken = ref(null)
  const loading = ref(false)
  const error = ref(null)
  const _initialized = ref(false)

  // Getters
  const isAuthenticated = computed(() => !!accessToken.value)

  // Actions
  const login = async (email, password) => {
    loading.value = true
    error.value = null
    try {
      const response = await authService.login(email, password)
      accessToken.value = response.access_token
      user.value = response.user
      return true
    } catch (err) {
      error.value = err.response?.data?.error || 'Login failed'
      return false
    } finally {
      loading.value = false
    }
  }

  const logout = async () => {
    try {
      await authService.logout()
    } catch {
      // Ignore errors, proceed with local logout
    } finally {
      accessToken.value = null
      user.value = null
    }
  }

  const refreshToken = async () => {
    try {
      const response = await authService.refresh()
      accessToken.value = response.access_token
      user.value = response.user
      return true
    } catch {
      accessToken.value = null
      user.value = null
      return false
    }
  }

  const setToken = (token) => {
    accessToken.value = token
  }

  const setUser = (userData) => {
    user.value = userData
  }

  return {
    user,
    accessToken,
    loading,
    error,
    isAuthenticated,
    _initialized,
    login,
    logout,
    refreshToken,
    setToken,
    setUser
  }
})
