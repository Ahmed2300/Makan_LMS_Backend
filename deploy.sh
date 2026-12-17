git pull origin main
rm -r vendor
composer install --ignore-platform-reqs
php artisan octan:reload
php artisan queue:restart
php artisan reverb:restart