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
        <p v-if="user">
          Logged in as: <strong>{{ user.email }}</strong>
        </p>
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
