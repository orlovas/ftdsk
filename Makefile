.PHONY: up down test lint fix invite plugin-zip

up:
	docker compose up -d --build

down:
	docker compose down

test:
	docker compose exec app php artisan test

lint:
	docker compose exec app vendor/bin/pint --test
	docker compose exec app vendor/bin/phpstan analyse --no-progress --memory-limit=1G

fix:
	docker compose exec app vendor/bin/pint

# make invite ARGS="--slug=jonas --plan=free"
invite:
	docker compose exec app php artisan ftdsk:invite $(ARGS)

# Lightroom įskiepio ZIP į public/downloads (D-501). Pakeitus įskiepį – pakelti versiją (Info.lua, FtdskTransport.lua,
# config/ftdsk.php), paleisti šitą, įtraukti naują failą ir ištrinti seną.
plugin-zip:
	docker compose exec app php artisan ftdsk:plugin-zip
