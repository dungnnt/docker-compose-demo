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
