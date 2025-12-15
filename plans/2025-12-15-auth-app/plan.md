# Authentication Application - Implementation Plan

**Created:** 2025-12-15 | **Status:** Planning | **Scope:** Login-only (no registration/password reset)

## Tech Stack

| Layer | Technology |
|-------|------------|
| Frontend | Vue 3 (Composition API) + Pinia + Axios |
| Backend | PHP 8.2 (no framework) + firebase/php-jwt |
| Database | MySQL 8.0 (Docker) |
| Web Server | Nginx (reverse proxy + SPA routing) |
| SSL | Let's Encrypt (Certbot) |
| Deployment | DigitalOcean Droplet / Cloudflare Pages |

## Architecture

```
[Vue 3 SPA] --> [Nginx] --> [PHP-FPM] --> [MySQL]
     |              |
     |              +-- Static files / SPA fallback
     +-- JWT in Authorization header
```

## Implementation Phases

| # | Phase | Priority | Status | File |
|---|-------|----------|--------|------|
| 1 | Project Setup | P0 | Pending | [phase-01-project-setup.md](./phase-01-project-setup.md) |
| 2 | Backend API | P0 | Pending | [phase-02-backend-api.md](./phase-02-backend-api.md) |
| 3 | Frontend | P0 | Pending | [phase-03-frontend.md](./phase-03-frontend.md) |
| 4 | Docker Configs | P1 | Pending | [phase-04-docker-configs.md](./phase-04-docker-configs.md) |
| 5 | Deployment | P1 | Pending | [phase-05-deployment.md](./phase-05-deployment.md) |

## Research Reports

- [PHP JWT Auth Best Practices](../reports/research-php-jwt-auth.md)
- [Vue 3 SPA Authentication Patterns](../reports/research-vue3-auth.md)
- [Docker Production Setup](../reports/research-docker-production.md)

## Key Decisions

1. **Token Strategy:** Access token (15 min) in memory + Refresh token (7 days) in httpOnly cookie
2. **State Management:** Pinia store for auth state, composable for component access
3. **CORS:** Whitelist specific origins, support credentials
4. **Security:** HS256 algorithm, bcrypt passwords, HTTPS-only cookies

## Deliverables

- `/api/auth/login` - POST, returns access token + sets refresh cookie
- `/api/auth/refresh` - POST, returns new access token using refresh cookie
- `/api/auth/logout` - POST, invalidates refresh token
- `/api/user/me` - GET, returns authenticated user data
- Vue login page with form validation
- Protected dashboard route with auth guard

## Estimated Effort

| Phase | Hours |
|-------|-------|
| Phase 1 | 2-3h |
| Phase 2 | 4-6h |
| Phase 3 | 3-4h |
| Phase 4 | 2-3h |
| Phase 5 | 2-3h |
| **Total** | **13-19h** |

## Success Criteria

- [ ] User can login with email/password
- [ ] Access token auto-refreshes on 401
- [ ] Protected routes redirect to login
- [ ] Logout invalidates session
- [ ] Docker builds succeed for both configurations
- [ ] SSL works in production

---

**Next Step:** Begin Phase 1 - Project Setup
