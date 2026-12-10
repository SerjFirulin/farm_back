# Builds the containers, installs Composer dependencies and starts the stack.
Set-Location $PSScriptRoot

docker compose build
docker compose up -d
docker compose exec php composer install --no-interaction
docker compose exec php php bin/console about
Write-Host "API: http://localhost:8080  API docs: http://localhost:8080/api/doc  Mailpit: http://localhost:8025"
