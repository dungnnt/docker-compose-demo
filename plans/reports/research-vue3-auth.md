# Vue 3 SPA Authentication Patterns Research

## 1. State Management: Pinia vs Composables

**Recommendation**: Use **Pinia for global auth state** (easier debugging, DevTools), **composables for feature-specific logic**.

### Pinia Auth Store
```javascript
// stores/auth.js
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import authService from '@/services/authService'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const token = ref(localStorage.getItem('token'))
  const isAuthenticated = computed(() => !!token.value)

  const login = async (credentials) => {
    const response = await authService.login(credentials)
    token.value = response.token
    user.value = response.user
    localStorage.setItem('token', response.token)
  }

  const logout = () => {
    token.value = null
    user.value = null
    localStorage.removeItem('token')
  }

  return { user, token, isAuthenticated, login, logout }
})
```

### Composable for Auth Logic
```javascript
// composables/useAuth.js
import { computed } from 'vue'
import { useAuthStore } from '@/stores/auth'

export const useAuth = () => {
  const store = useAuthStore()

  return {
    user: computed(() => store.user),
    isAuthenticated: computed(() => store.isAuthenticated),
    login: store.login,
    logout: store.logout
  }
}
```

**Performance**: Composables ~1.5x faster than Pinia, negligible for most apps.

---

## 2. Axios JWT Interceptors

```javascript
// services/api.js
import axios from 'axios'
import { useAuthStore } from '@/stores/auth'

const api = axios.create({ baseURL: import.meta.env.VITE_API_URL })

api.interceptors.request.use((config) => {
  const store = useAuthStore()
  if (store.token) {
    config.headers.Authorization = `Bearer ${store.token}`
  }
  return config
})

api.interceptors.response.use(
  response => response,
  async (error) => {
    const originalRequest = error.config

    if (error.response?.status === 401 && !originalRequest._retry) {
      originalRequest._retry = true
      try {
        const store = useAuthStore()
        const newToken = await authService.refreshToken()
        store.token = newToken
        originalRequest.headers.Authorization = `Bearer ${newToken}`
        return api(originalRequest)
      } catch {
        store.logout()
        window.location.href = '/login'
      }
    }
    return Promise.reject(error)
  }
)

export default api
```

**Key Points**:
- Use `_retry` flag to prevent infinite loops
- Refresh token on 401 response
- Auto-redirect to login on refresh failure

---

## 3. Route Guards for Protected Routes

```javascript
// router/index.js
import { createRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const routes = [
  { path: '/login', component: LoginView },
  {
    path: '/dashboard',
    component: DashboardView,
    meta: { requiresAuth: true }
  }
]

const router = createRouter({ history: createWebHistory(), routes })

router.beforeEach((to, from, next) => {
  const store = useAuthStore()
  const requiresAuth = to.matched.some(record => record.meta.requiresAuth)

  if (requiresAuth && !store.isAuthenticated) {
    next('/login')
  } else if (to.path === '/login' && store.isAuthenticated) {
    next('/dashboard')
  } else {
    next()
  }
})

export default router
```

**Best Practice**: Combine route meta fields with Pinia for centralized logic.

---

## 4. Token Storage Strategy: httpOnly Cookies vs localStorage

| Method | Pros | Cons |
|--------|------|------|
| **localStorage** | Simple, accessible | XSS vulnerable |
| **httpOnly Cookies** | XSS-safe, auto-sent | CSRF risk, 4KB limit |
| **Hybrid (Recommended)** | Best security | Complex implementation |

### Hybrid Approach (2025 Best Practice)
```javascript
// store access token in memory, refresh token in httpOnly cookie
const accessToken = ref(null) // Memory only

const login = async (credentials) => {
  const response = await authService.login(credentials)
  accessToken.value = response.accessToken
  // Refresh token auto-stored as httpOnly cookie by server
}

// On page reload, silently refresh
onMounted(async () => {
  try {
    const newAccessToken = await authService.refreshToken()
    accessToken.value = newAccessToken
  } catch {
    router.push('/login')
  }
})
```

**Server-side setup** (PHP):
```php
setcookie('refreshToken', $token, [
    'expires' => time() + 604800,
    'path' => '/',
    'httpOnly' => true,
    'secure' => true,
    'sameSite' => 'Lax'
]);
```

---

## 5. Implementation Summary

| Component | Recommendation |
|-----------|-----------------|
| **State** | Pinia + useAuth composable |
| **Interceptor** | Axios with request/response handlers |
| **Guards** | router.beforeEach + meta fields |
| **Storage** | Hybrid: in-memory access + httpOnly refresh |
| **Refresh** | Auto-refresh on 401, silent refresh on mount |

---

## Unresolved Questions
- CORS preflight handling with JWT in cross-origin scenarios
- Token revocation strategy (blacklist vs expiration)
- Multi-device session management
