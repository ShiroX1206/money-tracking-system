FROM php:8.2-apache
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite headers
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY . /var/www/html/
RUN printf '%s\n' 'ServerTokens Prod' 'ServerSignature Off' > /etc/apache2/conf-available/security-hardening.conf && a2enconf security-hardening
RUN printf '%s\n' '<Directory /var/www/html>' '    AllowOverride All' '</Directory>' > /etc/apache2/conf-available/allowoverride.conf && a2enconf allowoverride
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD php -r "exit(@file_get_contents('http://127.0.0.1/health.php') === false ? 1 : 0);"
EXPOSE 80
