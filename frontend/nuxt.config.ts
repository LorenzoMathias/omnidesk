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
      htmlAttrs: {
        lang: 'pt-BR',
      },
      meta: [
        { charset: 'utf-8' },
        { name: 'viewport', content: 'width=device-width, initial-scale=1' },
      ],
      link: [
        { rel: 'preconnect', href: 'https://fonts.googleapis.com' },
        { rel: 'preconnect', href: 'https://fonts.gstatic.com', crossorigin: '' },
        {
          rel: 'stylesheet',
          href: 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap',
        },
      ],
      script: [
        {
          innerHTML: `(function(){try{var c=document.cookie.match(/(?:^|; )omnidesk_theme=(dark|light)/);var t=(c&&c[1])||localStorage.getItem('omnidesk_theme')||'light';if(t==='dark'){document.documentElement.classList.add('dark');}}catch(e){}})();`,
        },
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
