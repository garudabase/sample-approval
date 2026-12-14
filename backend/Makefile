.PHONY: up down test phpstan cs-check cs-fix console

DOCKER_PHP := docker run --rm --network host -u $$(id -u):$$(id -g) -v $$(pwd):/app -w /app garudabase-php:8.4

up:
	docker compose up -d

down:
	docker compose down

test:
	$(DOCKER_PHP) php bin/phpunit

phpstan:
	$(DOCKER_PHP) vendor/bin/phpstan analyse --memory-limit=512M

cs-check:
	$(DOCKER_PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(DOCKER_PHP) vendor/bin/php-cs-fixer fix

console:
	$(DOCKER_PHP) php bin/console $(CMD)
