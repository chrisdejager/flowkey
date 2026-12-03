# The preview image's nginx: the built Angular app plus prod.conf. Built in CI with the repo as the extra build
# context "app" (docker buildx build docker/nginx --build-context app=.), like the php prod image.

# Same node as the web service in compose.yaml.
FROM node:24-alpine AS build
WORKDIR /web
COPY --from=app web/package.json web/package-lock.json ./
# The optional build secret ca-certificates: CAs for npm to trust as well (Makefile: BUILD_CA_CERTS). Without it
# (CI, a laptop) nothing changes.
RUN --mount=type=secret,id=ca-certificates \
    if [ -s /run/secrets/ca-certificates ]; then export NODE_EXTRA_CA_CERTS=/run/secrets/ca-certificates; fi \
    && npm ci --no-audit --no-fund
COPY --from=app web/angular.json web/tsconfig.json web/tsconfig.app.json ./
COPY --from=app web/public ./public
COPY --from=app web/src ./src
RUN NG_CLI_ANALYTICS=false npx ng build

# Same nginx as compose.yaml.
FROM nginx:1.30-alpine
# 00-: conf.d is included in alphabetical order, and default.conf uses its log format.
COPY request-id.conf /etc/nginx/conf.d/00-request-id.conf
COPY prod.conf /etc/nginx/conf.d/default.conf
COPY --from=build /web/dist/flowkey/browser /usr/share/nginx/html
