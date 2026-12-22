export default defineNuxtConfig({
  compatibilityDate: '2025-05-01',
  devtools: { enabled: false },

  // SPA mode ideal para cliente público OAuth 2.1 + PKCE (Web Crypto API)
  ssr: false,

  modules: ['@nuxtjs/tailwindcss'],

  css: ['~/assets/css/main.css'],

  app: {
    head: {
      title: 'OmniDesk — Portal Corporativo de Help Desk',
      meta: [
        { charset: 'utf-8' },
        { name: 'viewport', content: 'width=device-width, initial-scale=1' },
      ],
    },
  },

  runtimeConfig: {
    public: {
      apiBase: 'http://localhost:8000',
      ssoClientId: '01950000-0000-7000-8000-000000000001',
      ssoRedirectUri: 'http://localhost:3000/auth/callback',
    },
  },

  typescript: {
    strict: true,
    typeCheck: false,
  },
})
