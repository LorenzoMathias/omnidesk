FROM node:22-alpine

WORKDIR /app

# Instala dependências nativas leves caso algum módulo Nuxt/Nitro precise
RUN apk add --no-cache libc6-compat

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 3000

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0", "--port", "3000"]
