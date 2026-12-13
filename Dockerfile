# Container image for Railway (or any Docker host).
# Plain PHP, no framework: PHP's built-in web server serves public/.
FROM php:8.3-cli-alpine

ENV PHP_CLI_SERVER_WORKERS=4 \
    TZ=Asia/Kolkata

WORKDIR /app
COPY . /app
RUN cp deploy/config.php config.php \
 && rm -rf tests .git \
 && mkdir -p storage/logs

EXPOSE 8080
CMD ["/app/deploy/start.sh"]
