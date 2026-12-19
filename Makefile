MAKEFLAGS += --no-print-directory

.PHONY: help
help: Makefile
	@echo "Available commands:"
	@sed -n -E 's/^([^#:]*):[^#]*##(.*)/  \1|\2/p' $< | column -t -s '|'

.PHONY: dev
dev: ## start the dev server
	@php -S localhost:8000 server.php

.PHONY: test
test: ## run unit tests
	@php bin/phpunit

.PHONY: e2e
e2e: ## run e2e tests
	@cd e2e && npm run test

.PHONY: seed
seed: ## setup db with fake data
	@php bin/seed
