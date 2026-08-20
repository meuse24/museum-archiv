FROM mcr.microsoft.com/playwright:v1.62.1-noble

WORKDIR /workspace/src/client

COPY src/client/package.json src/client/package-lock.json ./
RUN npm ci

COPY src/client/ ./

CMD ["npm", "run", "test:e2e"]
