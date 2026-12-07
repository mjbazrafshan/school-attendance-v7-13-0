ARG PHP_IMAGE=php:8.4-cli-alpine@sha256:d64c04fbee7a93c48226fe40380b5e121856d90739dadb7c74574f9995338700
FROM ${PHP_IMAGE}

RUN apk add --no-cache git libzip python3 \
    && apk add --no-cache --virtual .qa-build-dependencies $PHPIZE_DEPS libzip-dev \
    && docker-php-ext-install -j2 pdo_mysql zip pcntl \
    && apk del .qa-build-dependencies \
    && php -r 'foreach (["pdo_mysql", "zip", "simplexml", "mbstring", "session", "ctype", "openssl", "zlib", "pcntl", "posix"] as $extension) { if (!extension_loaded($extension)) { fwrite(STDERR, "$extension unavailable\n"); exit(1); } }'
