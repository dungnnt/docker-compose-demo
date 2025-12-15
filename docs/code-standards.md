# Code Standards & Best Practices

## Overview

This document defines coding standards, naming conventions, and best practices for the auth-vue-php-mysql project. All contributors should follow these guidelines to maintain consistency, readability, and security across the codebase.

---

## PHP Backend Standards

### Architecture & Organization

#### Directory Structure
```
backend/src/
├── Config/       # Configuration and initialization
├── Controllers/  # HTTP request handlers
├── Middleware/   # Request/response processing
├── Models/       # Database queries and records
└── Services/     # Business logic and utilities
```

#### Namespace Convention
- **Pattern**: `App\{Directory}\{ClassName}`
- **Example**: `App\Controllers\AuthController`
- **Rule**: PSR-4 autoloading, matches directory structure

#### File Organization
- **One class per file** - No exceptions
- **File name matches class name**: `AuthController.php` contains class `AuthController`
- **No procedural code** at module level (except require/use statements)

### Naming Conventions

#### Classes
- **Style**: PascalCase
- **Examples**: `AuthController`, `JwtService`, `RefreshToken`
- **Suffix Convention**:
  - Controllers end with `Controller`
  - Services end with `Service`
  - Models are singular nouns
  - Middleware ends with `Middleware`

#### Methods & Functions
- **Style**: camelCase
- **Verbs first**: `encode()`, `findByEmail()`, `deleteByToken()`
- **Boolean methods**: Start with `is`, `has`, `can`
  - Examples: `isExpired()`, `hasValidToken()`
- **Getters/Setters**: Optional (direct property access preferred for simple getters)

#### Constants
- **Style**: UPPER_SNAKE_CASE
- **Examples**: `JWT_SECRET`, `TOKEN_EXPIRY`, `DB_HOST`
- **Usage**: Environment-derived constants at class/method level

#### Properties
- **Style**: camelCase with type hints
- **Visibility**: private by default, protected when needed
- **Examples**:
  ```php
  private string $secret;
  private int $expiry;
  protected array $config;
  ```

### Code Style

#### Spacing & Formatting
```php
// Classes: 2 blank lines before class declaration
class AuthController
{
    // Methods: 1 blank line between methods
    public function login(): void
    {
        // 4-space indentation (NO TABS)
    }

    public function refresh(): void
    {
    }
}
```

#### Type Hints (Required)
```php
// Function parameters and return types
public function encode(array $userData): string

public function findByEmail(string $email): ?array

public function delete(int $id): bool

// Constructor injection with types
public function __construct(PDO $db, JwtService $jwt)
{
    $this->db = $db;
    $this->jwt = $jwt;
}
```

#### Visibility Modifiers (Explicit)
```php
// Always explicit visibility
public function publicMethod(): void {}
protected function protectedMethod(): void {}
private function privateMethod(): void {}

// NOT: function method() {} (implicit public)
```

#### String Handling
```php
// Use double quotes for strings with variables
$message = "User {$email} logged in";

// Use single quotes for static strings
$constant = 'localhost';

// Use heredoc for long strings
$sql = <<<SQL
    SELECT * FROM users
    WHERE email = ?
SQL;
```

### Error Handling

#### Exception Handling
```php
// Specific exceptions
try {
    $token = JWT::decode($token, new Key($secret, 'HS256'));
} catch (ExpiredException $e) {
    http_response_code(401);
    echo json_encode(['error' => 'Token expired']);
    return;
} catch (Exception $e) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid token']);
    return;
}

// Never silently catch without action
// DON'T DO: } catch (Exception $e) { } // Bad!
```

#### Error Responses
```php
// Always include HTTP status code
http_response_code(400);

// Always return JSON with error structure
echo json_encode(['error' => 'Descriptive error message']);

// Log detailed errors server-side
error_log("Detailed error: {$e->getMessage()}");
```

#### Input Validation
```php
// Validate type
$email = trim($input['email'] ?? '');
$password = $input['password'] ?? '';

// Check required fields
if (empty($email) || empty($password)) {
    http_response_code(400);
    echo json_encode(['error' => 'Email and password required']);
    return;
}

// Validate format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid email format']);
    return;
}
```

### Security Practices

#### Password Verification
```php
// Timing-attack resistant verification
$dummyHash = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
$validPassword = password_verify($password, $user['password'] ?? $dummyHash);

// Always delay on invalid credentials
if (!validPassword) {
    usleep(random_int(100000, 300000));
    // Return error
}
```

#### Token Handling
```php
// Never log tokens
// DON'T: error_log("Token: {$token}");

// Validate token length before processing
if (strlen($token) < 32) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid token']);
    return;
}

// Hash tokens before storage
$hashedToken = hash('sha256', $token);
```

#### CORS & Security Headers
```php
// Validate origin against whitelist
$allowedOrigins = array_filter(explode(',', $_ENV['ALLOWED_ORIGINS'] ?? ''));
if (!in_array($_SERVER['HTTP_ORIGIN'] ?? '', $allowedOrigins)) {
    http_response_code(403);
    return;
}

// Set security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Strict-Transport-Security: max-age=31536000');
```

### Database Practices

#### Query Patterns
```php
// Use prepared statements (PDO)
$stmt = $this->db->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Never concatenate user input
// DON'T: "SELECT * FROM users WHERE email = '$email'";
```

#### Transaction Handling
```php
// Use transactions for multi-step operations
try {
    $this->db->beginTransaction();
    $this->deleteOldToken($userId);
    $this->createNewToken($userId);
    $this->db->commit();
} catch (Exception $e) {
    $this->db->rollBack();
    throw $e;
}
```

#### Connection Management
```php
// Use singleton for single connection
public static function getConnection(): PDO
{
    if (!isset(self::$connection)) {
        self::$connection = new PDO(...);
    }
    return self::$connection;
}

// Close connection at shutdown if needed
// (PDO closes automatically, but explicit is OK)
```

---

## Vue 3 Frontend Standards

### Architecture & Organization

#### Directory Structure
```
frontend/src/
├── composables/  # Reusable component logic
├── router/       # Routes and navigation
├── services/     # API communication
├── stores/       # Pinia state management
└── views/        # Page-level components
```

#### File Naming
- **Components**: PascalCase (`.vue`)
  - `LoginView.vue`, `DashboardView.vue`, `UserProfile.vue`
- **Composables**: camelCase (`.js`)
  - `useAuth.js`, `useApi.js`, `useForm.js`
- **Services**: camelCase (`.js`)
  - `authService.js`, `api.js`, `userService.js`
- **Stores**: camelCase (`.js`)
  - `auth.js`, `user.js`, `notification.js`

### Component Standards

#### Single-File Component Structure
```vue
<script setup>
// 1. Imports
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import authService from '@/services/authService'

// 2. Composables
const router = useRouter()
const authStore = useAuthStore()

// 3. Props & Emits
defineProps({
  title: String,
  isLoading: Boolean
})
defineEmits(['submit', 'cancel'])

// 4. Reactive State
const form = ref({
  email: '',
  password: ''
})
const errors = ref({})

// 5. Computed Properties
const isFormValid = computed(() => {
  return form.value.email && form.value.password
})

// 6. Methods
const handleSubmit = async () => {
  // Logic here
}

// 7. Lifecycle hooks (if needed)
onMounted(() => {
  // Logic here
})
</script>

<template>
  <!-- Template -->
</template>

<style scoped>
/* Scoped styles only */
</style>
```

#### Naming Conventions

**Props**:
```vue
<!-- Props use camelCase in JS, kebab-case in template -->
<script setup>
defineProps({
  isLoading: Boolean,
  maxAttempts: Number,
  onSuccessMessage: String
})
</script>

<template>
  <button :disabled="isLoading">
    {{ onSuccessMessage }}
  </button>
</template>
```

**Emits**:
```vue
<!-- Emits use kebab-case -->
<script setup>
defineEmits({
  'on-submit': {
    validator: (payload) => typeof payload === 'object'
  },
  'on-cancel': null
})

const emit = defineEmits(['on-submit', 'on-cancel'])

const handleSubmit = () => {
  emit('on-submit', { formData })
}
</script>
```

**Methods**:
```vue
<script setup>
// Handler methods: handle{Event}
const handleSubmit = () => {}
const handleClick = () => {}
const handleError = () => {}

// Computed/derived: is{State}, has{Property}
const isValid = computed(() => form.value.valid)
const hasErrors = computed(() => Object.keys(errors.value).length > 0)
</script>
```

### State Management (Pinia)

#### Store Pattern
```javascript
// stores/auth.js
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'

export const useAuthStore = defineStore('auth', () => {
  // State
  const user = ref(null)
  const accessToken = ref(null)
  const isLoading = ref(false)
  const error = ref(null)

  // Getters
  const isAuthenticated = computed(() => !!accessToken.value)

  // Actions
  const login = async (email, password) => {
    isLoading.value = true
    error.value = null
    try {
      // API call
      return true
    } catch (err) {
      error.value = err.message
      return false
    } finally {
      isLoading.value = false
    }
  }

  // Return public API
  return {
    // State (expose only what's needed)
    user,
    accessToken,
    isLoading,
    error,
    // Getters
    isAuthenticated,
    // Actions
    login
  }
})
```

#### Store Usage
```vue
<script setup>
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()

// Direct state access
const user = authStore.user

// Computed properties
const isAuth = authStore.isAuthenticated

// Actions
await authStore.login(email, password)
</script>
```

### Services & Composables

#### API Service Pattern
```javascript
// services/authService.js
import api from './api'

export default {
  async login(email, password) {
    const response = await api.post('/auth/login', {
      email,
      password
    })
    return response.data
  },

  async refresh() {
    const response = await api.post('/auth/refresh')
    return response.data
  },

  async logout() {
    await api.post('/auth/logout')
  }
}
```

#### Composable Pattern
```javascript
// composables/useAuth.js
import { computed } from 'vue'
import { useAuthStore } from '@/stores/auth'

export function useAuth() {
  const store = useAuthStore()

  const user = computed(() => store.user)
  const isAuthenticated = computed(() => store.isAuthenticated)

  const login = async (email, password) => {
    return await store.login(email, password)
  }

  const logout = async () => {
    await store.logout()
  }

  return {
    user,
    isAuthenticated,
    login,
    logout
  }
}
```

### Router Guards

#### Navigation Guard Pattern
```javascript
// router/index.js
router.beforeEach((to, from, next) => {
  const store = useAuthStore()

  // Initialize on first load
  if (!store._initialized) {
    store._initialized = true
    store.refreshToken()
  }

  // Check route meta
  if (to.meta.requiresAuth && !store.isAuthenticated) {
    next({ name: 'Login' })
  } else if (to.meta.guest && store.isAuthenticated) {
    next({ name: 'Dashboard' })
  } else {
    next()
  }
})
```

#### Route Meta Standards
```javascript
const routes = [
  {
    path: '/dashboard',
    component: Dashboard,
    meta: {
      requiresAuth: true,        // Boolean flag
      title: 'Dashboard'         // Page title
    }
  },
  {
    path: '/login',
    component: Login,
    meta: {
      guest: true,               // Guest-only page
      title: 'Login'
    }
  }
]
```

### HTTP Client (Axios)

#### Interceptor Pattern
```javascript
// services/api.js
import axios from 'axios'
import { useAuthStore } from '@/stores/auth'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  withCredentials: true
})

// Request: Add auth token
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

// Response: Handle 401 and refresh
api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const originalRequest = error.config

    if (
      error.response?.status === 401 &&
      !originalRequest._retry &&
      !originalRequest.url.includes('/auth/refresh')
    ) {
      originalRequest._retry = true
      const store = useAuthStore()

      if (await store.refreshToken()) {
        originalRequest.headers.Authorization = `Bearer ${store.accessToken}`
        return api(originalRequest)
      }
    }

    return Promise.reject(error)
  }
)

export default api
```

### Styling Standards

#### Scoped Styles Only
```vue
<!-- YES: Scoped styles -->
<style scoped>
.container {
  padding: 16px;
}
</style>

<!-- NO: Global styles in components -->
<style>
.container { /* affects entire app */ }
</style>
```

#### CSS Naming Convention
```vue
<style scoped>
/* Component root: {ComponentName}__root or just use component name */
.login-view {
  padding: 2rem;
}

/* Child elements: {parent}_{child} or BEM notation */
.login-view__form {
  display: flex;
}

.login-view__input {
  margin: 1rem 0;
}

.login-view__button {
  padding: 0.5rem 1rem;
}
</style>
```

#### CSS Variables
```vue
<!-- Define in App.vue or main CSS -->
<style scoped>
:root {
  --color-primary: #1f2937;
  --color-danger: #ef4444;
  --spacing-xs: 0.25rem;
  --spacing-sm: 0.5rem;
  --spacing-md: 1rem;
}

/* Use in components */
.button {
  padding: var(--spacing-sm) var(--spacing-md);
  background-color: var(--color-primary);
}
</style>
```

---

## Testing Standards

### Backend Testing

#### Test File Naming
- **Pattern**: `{ClassName}Test.php`
- **Location**: `backend/tests/` (same structure as src/)
- **Example**: `backend/tests/Controllers/AuthControllerTest.php`

#### PHPUnit Standard
```php
namespace Tests\Controllers;

use PHPUnit\Framework\TestCase;
use App\Controllers\AuthController;

class AuthControllerTest extends TestCase
{
    private AuthController $controller;

    protected function setUp(): void
    {
        $this->controller = new AuthController();
    }

    public function testLoginWithValidCredentials(): void
    {
        // Test logic
        $this->assertTrue(true);
    }

    public function testLoginWithInvalidCredentials(): void
    {
        // Test logic
        $this->assertFalse(false);
    }
}
```

### Frontend Testing

#### Vitest Standard
```javascript
// {ComponentName}.spec.js
import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import LoginView from '@/views/LoginView.vue'

describe('LoginView', () => {
  let wrapper

  beforeEach(() => {
    wrapper = mount(LoginView)
  })

  it('renders login form', () => {
    expect(wrapper.find('.login-view').exists()).toBe(true)
  })

  it('submits form with valid credentials', async () => {
    await wrapper.vm.handleSubmit()
    expect(wrapper.vm.isLoading).toBe(false)
  })
})
```

---

## Common Patterns

### Request/Response Pattern (Backend)
```php
// 1. Parse input
$input = json_decode(file_get_contents('php://input'), true);
$email = trim($input['email'] ?? '');

// 2. Validate
if (empty($email)) {
    http_response_code(400);
    echo json_encode(['error' => 'Email required']);
    return;
}

// 3. Process
$user = $this->userModel->findByEmail($email);
if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'User not found']);
    return;
}

// 4. Return success
http_response_code(200);
echo json_encode(['user' => $user]);
```

### Async/Await Pattern (Frontend)
```vue
<script setup>
const isLoading = ref(false)
const error = ref(null)

const handleSubmit = async () => {
  isLoading.value = true
  error.value = null

  try {
    const response = await authService.login(email, password)
    // Handle success
  } catch (err) {
    error.value = err.response?.data?.error || 'An error occurred'
  } finally {
    isLoading.value = false
  }
}
</script>
```

---

## Security Checklist

### PHP Backend
- [ ] All user input validated and sanitized
- [ ] Prepared statements used for all database queries
- [ ] Passwords hashed with bcrypt (cost 12)
- [ ] Tokens hashed before database storage
- [ ] JWT secret minimum 32 characters
- [ ] CORS origin validated against whitelist
- [ ] Security headers set on all responses
- [ ] Errors logged but not exposed to users
- [ ] No sensitive data in error messages
- [ ] HTTPS enforced in production

### Vue Frontend
- [ ] No sensitive data stored in localStorage/sessionStorage
- [ ] HTTPS required for API calls in production
- [ ] Token refresh automatic, user-transparent
- [ ] CSRF tokens if using state-changing cookies
- [ ] Input validation (client and server)
- [ ] XSS prevention via Vue auto-escaping
- [ ] No console.log() of sensitive data in production
- [ ] Secrets not committed in code

---

## Code Review Checklist

### All Changes
- [ ] Code follows naming conventions
- [ ] Type hints present (PHP/TypeScript)
- [ ] Error handling implemented
- [ ] Security implications considered
- [ ] Performance impact minimal
- [ ] No hardcoded secrets/credentials
- [ ] Comments explain "why", not "what"

### Backend Changes
- [ ] Database queries use prepared statements
- [ ] Input validated and sanitized
- [ ] HTTP status codes correct
- [ ] Response format consistent
- [ ] Error messages user-appropriate

### Frontend Changes
- [ ] Components are single-responsibility
- [ ] State management via Pinia
- [ ] Props/emits properly typed
- [ ] Async operations use try/catch
- [ ] Loading/error states handled
- [ ] Accessibility (a11y) considered

