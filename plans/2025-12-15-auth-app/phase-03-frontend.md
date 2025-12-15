# Phase 3: Frontend

**Priority:** P0 | **Status:** Pending | **Est. Hours:** 3-4h

## Context Links

- [Main Plan](./plan.md)
- [Phase 2: Backend API](./phase-02-backend-api.md)
- [Vue 3 Auth Research](../reports/research-vue3-auth.md)

---

## Overview

Build Vue 3 SPA with login form, protected dashboard, and authentication state management. Uses Composition API, Pinia for state, Vue Router for navigation guards.

---

## Key Insights

From research report:
- Pinia for global auth state (DevTools support, persistence)
- Composables for component-level auth logic
- Axios interceptors for automatic token attachment and refresh
- Store access token in memory (not localStorage) for security
- Silent refresh on page load using httpOnly cookie

---

## Requirements

### Functional
- Login form with email/password validation
- Auto-redirect to dashboard after login
- Protected dashboard route
- Logout functionality
- Auto-refresh access token on 401

### Non-Functional
- Form validation feedback
- Loading states during API calls
- Error message display
- Responsive design

---

## Architecture

```
Vue 3 Application Structure:
┌─────────────────────────────────────────────────────┐
│                      App.vue                        │
│  ┌────────────────┐    ┌────────────────────────┐   │
│  │  Router View   │    │     Pinia Store        │   │
│  │  ├─ Login      │◄───│  ├─ user              │   │
│  │  └─ Dashboard  │    │  ├─ accessToken       │   │
│  └────────────────┘    │  ├─ isAuthenticated   │   │
│          ▲             │  └─ login/logout      │   │
│          │             └────────────────────────┘   │
│          │                        ▲                 │
│  ┌───────┴────────┐              │                 │
│  │  Route Guards  │──────────────┤                 │
│  └────────────────┘              │                 │
│                         ┌────────┴─────────┐       │
│                         │  Axios Instance  │       │
│                         │  + Interceptors  │       │
│                         └──────────────────┘       │
└─────────────────────────────────────────────────────┘
```

---

## Related Code Files

| File | Purpose |
|------|---------|
| `frontend/src/main.js` | App bootstrap |
| `frontend/src/stores/auth.js` | Pinia auth store |
| `frontend/src/composables/useAuth.js` | Auth composable |
| `frontend/src/services/api.js` | Axios instance + interceptors |
| `frontend/src/services/authService.js` | Auth API calls |
| `frontend/src/router/index.js` | Routes + guards |
| `frontend/src/views/LoginView.vue` | Login page |
| `frontend/src/views/DashboardView.vue` | Protected dashboard |
| `frontend/src/App.vue` | Root component |

---

## Implementation Steps

### Step 1: Main Entry Point

**frontend/src/main.js:**
```javascript
import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import './style.css'

const app = createApp(App)
app.use(createPinia())
app.use(router)
app.mount('#app')
```

### Step 2: Pinia Auth Store

**frontend/src/stores/auth.js:**
```javascript
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import authService from '@/services/authService'

export const useAuthStore = defineStore('auth', () => {
  // State
  const user = ref(null)
  const accessToken = ref(null)
  const loading = ref(false)
  const error = ref(null)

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
    login,
    logout,
    refreshToken,
    setToken,
    setUser
  }
})
```

### Step 3: Auth Composable

**frontend/src/composables/useAuth.js:**
```javascript
import { computed } from 'vue'
import { useAuthStore } from '@/stores/auth'

export const useAuth = () => {
  const store = useAuthStore()

  return {
    user: computed(() => store.user),
    isAuthenticated: computed(() => store.isAuthenticated),
    loading: computed(() => store.loading),
    error: computed(() => store.error),
    login: store.login,
    logout: store.logout,
    refreshToken: store.refreshToken
  }
}
```

### Step 4: Axios Instance with Interceptors

**frontend/src/services/api.js:**
```javascript
import axios from 'axios'
import { useAuthStore } from '@/stores/auth'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  withCredentials: true, // Required for httpOnly cookies
  headers: {
    'Content-Type': 'application/json'
  }
})

// Request interceptor: attach access token
api.interceptors.request.use(
  (config) => {
    const store = useAuthStore()
    if (store.accessToken) {
      config.headers.Authorization = `Bearer ${store.accessToken}`
    }
    return config
  },
  (error) => Promise.reject(error)
)

// Response interceptor: handle 401, refresh token
api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const originalRequest = error.config

    // Skip retry for refresh endpoint itself
    if (error.response?.status === 401 && !originalRequest._retry && !originalRequest.url.includes('/auth/refresh')) {
      originalRequest._retry = true

      const store = useAuthStore()
      const refreshed = await store.refreshToken()

      if (refreshed) {
        originalRequest.headers.Authorization = `Bearer ${store.accessToken}`
        return api(originalRequest)
      }
    }

    return Promise.reject(error)
  }
)

export default api
```

### Step 5: Auth Service

**frontend/src/services/authService.js:**
```javascript
import api from './api'

const authService = {
  async login(email, password) {
    const response = await api.post('/auth/login', { email, password })
    return response.data
  },

  async refresh() {
    const response = await api.post('/auth/refresh')
    return response.data
  },

  async logout() {
    const response = await api.post('/auth/logout')
    return response.data
  },

  async getMe() {
    const response = await api.get('/user/me')
    return response.data
  }
}

export default authService
```

### Step 6: Router with Guards

**frontend/src/router/index.js:**
```javascript
import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const routes = [
  {
    path: '/',
    redirect: '/login'
  },
  {
    path: '/login',
    name: 'Login',
    component: () => import('@/views/LoginView.vue'),
    meta: { guest: true }
  },
  {
    path: '/dashboard',
    name: 'Dashboard',
    component: () => import('@/views/DashboardView.vue'),
    meta: { requiresAuth: true }
  }
]

const router = createRouter({
  history: createWebHistory(),
  routes
})

router.beforeEach(async (to, from, next) => {
  const store = useAuthStore()

  // Try silent refresh on first load if not authenticated
  if (!store.isAuthenticated && !store._initialized) {
    store._initialized = true
    await store.refreshToken()
  }

  const requiresAuth = to.matched.some(record => record.meta.requiresAuth)
  const isGuestOnly = to.matched.some(record => record.meta.guest)

  if (requiresAuth && !store.isAuthenticated) {
    next({ name: 'Login' })
  } else if (isGuestOnly && store.isAuthenticated) {
    next({ name: 'Dashboard' })
  } else {
    next()
  }
})

export default router
```

### Step 7: Login View

**frontend/src/views/LoginView.vue:**
```vue
<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'

const router = useRouter()
const { login, loading, error } = useAuth()

const email = ref('')
const password = ref('')
const validationError = ref('')

const handleSubmit = async () => {
  validationError.value = ''

  // Basic validation
  if (!email.value.trim()) {
    validationError.value = 'Email is required'
    return
  }
  if (!password.value) {
    validationError.value = 'Password is required'
    return
  }

  const success = await login(email.value, password.value)
  if (success) {
    router.push({ name: 'Dashboard' })
  }
}
</script>

<template>
  <div class="login-container">
    <div class="login-card">
      <h1>Login</h1>

      <form @submit.prevent="handleSubmit">
        <div class="form-group">
          <label for="email">Email</label>
          <input
            id="email"
            v-model="email"
            type="email"
            placeholder="Enter your email"
            autocomplete="email"
            :disabled="loading"
          />
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input
            id="password"
            v-model="password"
            type="password"
            placeholder="Enter your password"
            autocomplete="current-password"
            :disabled="loading"
          />
        </div>

        <div v-if="validationError || error" class="error-message">
          {{ validationError || error }}
        </div>

        <button type="submit" class="btn-login" :disabled="loading">
          {{ loading ? 'Logging in...' : 'Login' }}
        </button>
      </form>
    </div>
  </div>
</template>

<style scoped>
.login-container {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #f5f5f5;
}

.login-card {
  background: white;
  padding: 2rem;
  border-radius: 8px;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
  width: 100%;
  max-width: 400px;
}

h1 {
  margin: 0 0 1.5rem;
  text-align: center;
  color: #333;
}

.form-group {
  margin-bottom: 1rem;
}

label {
  display: block;
  margin-bottom: 0.5rem;
  font-weight: 500;
  color: #555;
}

input {
  width: 100%;
  padding: 0.75rem;
  border: 1px solid #ddd;
  border-radius: 4px;
  font-size: 1rem;
  box-sizing: border-box;
}

input:focus {
  outline: none;
  border-color: #4a90d9;
}

input:disabled {
  background: #f5f5f5;
}

.error-message {
  color: #e74c3c;
  font-size: 0.875rem;
  margin-bottom: 1rem;
  padding: 0.5rem;
  background: #ffeaea;
  border-radius: 4px;
}

.btn-login {
  width: 100%;
  padding: 0.75rem;
  background: #4a90d9;
  color: white;
  border: none;
  border-radius: 4px;
  font-size: 1rem;
  cursor: pointer;
  transition: background 0.2s;
}

.btn-login:hover:not(:disabled) {
  background: #357abd;
}

.btn-login:disabled {
  background: #ccc;
  cursor: not-allowed;
}
</style>
```

### Step 8: Dashboard View

**frontend/src/views/DashboardView.vue:**
```vue
<script setup>
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'

const router = useRouter()
const { user, logout } = useAuth()

const handleLogout = async () => {
  await logout()
  router.push({ name: 'Login' })
}
</script>

<template>
  <div class="dashboard-container">
    <header class="dashboard-header">
      <h1>Dashboard</h1>
      <button class="btn-logout" @click="handleLogout">Logout</button>
    </header>

    <main class="dashboard-content">
      <div class="welcome-card">
        <h2>Welcome!</h2>
        <p v-if="user">Logged in as: <strong>{{ user.email }}</strong></p>
        <p>This is a protected page. Only authenticated users can see this.</p>
      </div>
    </main>
  </div>
</template>

<style scoped>
.dashboard-container {
  min-height: 100vh;
  background: #f5f5f5;
}

.dashboard-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 1rem 2rem;
  background: white;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.dashboard-header h1 {
  margin: 0;
  color: #333;
}

.btn-logout {
  padding: 0.5rem 1rem;
  background: #e74c3c;
  color: white;
  border: none;
  border-radius: 4px;
  cursor: pointer;
  transition: background 0.2s;
}

.btn-logout:hover {
  background: #c0392b;
}

.dashboard-content {
  padding: 2rem;
}

.welcome-card {
  background: white;
  padding: 2rem;
  border-radius: 8px;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
  max-width: 600px;
}

.welcome-card h2 {
  margin: 0 0 1rem;
  color: #333;
}

.welcome-card p {
  margin: 0.5rem 0;
  color: #666;
}
</style>
```

### Step 9: App Component

**frontend/src/App.vue:**
```vue
<script setup>
import { RouterView } from 'vue-router'
</script>

<template>
  <RouterView />
</template>

<style>
* {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
}

body {
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
  -webkit-font-smoothing: antialiased;
}
</style>
```

### Step 10: Vite Configuration

**frontend/vite.config.js:**
```javascript
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import path from 'path'

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src')
    }
  },
  server: {
    port: 5173,
    proxy: {
      '/api': {
        target: 'http://localhost:8080',
        changeOrigin: true
      }
    }
  }
})
```

---

## Success Criteria

- [ ] Login form validates email/password
- [ ] Successful login redirects to dashboard
- [ ] Failed login shows error message
- [ ] Dashboard displays user email
- [ ] Logout clears state and redirects to login
- [ ] Direct navigation to /dashboard redirects to login if not authenticated
- [ ] Direct navigation to /login redirects to dashboard if authenticated
- [ ] Page refresh maintains auth state (via silent refresh)

---

## Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| XSS token theft | Low | High | Access token in memory only |
| Infinite refresh loop | Medium | Medium | Skip retry for refresh endpoint |
| Flash of wrong content | Low | Low | Check auth before route navigation |

---

## Security Considerations

- Never store access token in localStorage
- Use withCredentials for cookie-based refresh
- Validate input before sending to API
- Clear sensitive state on logout
- Use HTTPS in production

---

## Next Phase

After completing frontend, proceed to [Phase 4: Docker Configs](./phase-04-docker-configs.md)
