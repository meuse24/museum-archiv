FROM node:24-alpine

WORKDIR /workspace/src/client

COPY src/client/package.json src/client/package-lock.json ./
RUN npm ci

EXPOSE 5175

CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0", "--port", "5175"]
