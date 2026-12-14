FROM php:8.3-apache

# ไลบรารีเชื่อมต่อ PostgreSQL (Supabase)
RUN apt-get update && apt-get install -y libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# เปิดให้ .htaccess ทำงาน และให้ Apache ฟังพอร์ต 10000 (พอร์ตของ Render)
RUN a2enmod rewrite headers \
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:10000>/' /etc/apache2/sites-available/000-default.conf

COPY . /var/www/html/
RUN mkdir -p /var/www/html/uploads /var/www/html/results \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/results

EXPOSE 10000
