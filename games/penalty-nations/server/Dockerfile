FROM node:22-alpine
ENV NODE_ENV=production
WORKDIR /app
COPY games/penalty-nations/server/package.json ./
RUN npm install --omit=dev --no-audit --no-fund
COPY games/penalty-nations/server/server.js games/penalty-nations/server/schema.sql ./
RUN addgroup -S app && adduser -S app -G app && chown -R app:app /app
USER app
EXPOSE 8787
HEALTHCHECK --interval=20s --timeout=5s --start-period=20s --retries=3 CMD node -e "fetch('http://127.0.0.1:8787/health').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))"
CMD ["node","server.js"]
