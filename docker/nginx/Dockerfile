# Step 1: build the React app
FROM node:20-alpine AS frontend
WORKDIR /app
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ .
ARG VITE_API_URL=/api
ENV VITE_API_URL=$VITE_API_URL
RUN npm run build

# Step 2: Nginx serving the built files
FROM nginx:alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/studyconnect.conf /etc/nginx/studyconnect.conf
# Vite outputs "dist". Create React App outputs "build": change it below.
COPY --from=frontend /app/dist /usr/share/nginx/html