.PHONY: help serve test psalm cs migrate migrate-rollback webhook deploy deploy-server queue

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'

# ── Development ──────────────────────────────────────────

serve: ## Start RoadRunner server (HTTP + queue workers)
	./rr serve

queue: ## Watch queue processing (debug)
	php app.php queue:listen memory

# ── Code Quality ─────────────────────────────────────────

test: ## Run PHPUnit tests
	composer test

psalm: ## Run Psalm static analysis
	composer psalm

cs: ## Fix code style (PHP-CS-Fixer)
	composer cs:fix

lint: psalm cs ## Run all linters (psalm + cs:fix)

check: cs psalm test ## Run all checks (cs:fix, psalm, tests)

# ── Database ─────────────────────────────────────────────

migrate: ## Run database migrations
	php app.php migrate

migrate-rollback: ## Rollback last migration
	php app.php migrate:rollback

# ── Telegram ─────────────────────────────────────────────

webhook: ## Set Telegram webhook (usage: make webhook URL=https://example.com/api/telegram/webhook)
	php app.php telegram:set-webhook $(URL)

# ── Deployment ───────────────────────────────────────────

deploy: ## Deploy application to production
	cd ansible && ansible-playbook playbooks/deploy.yml

deploy-server: ## Full server setup (first time only)
	cd ansible && ansible-playbook playbooks/server.yml --ask-vault-pass

deploy-check: ## Dry-run deploy (no changes)
	cd ansible && ansible-playbook playbooks/deploy.yml --ask-vault-pass --check
