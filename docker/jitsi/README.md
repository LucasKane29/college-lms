# Jitsi Meet для College LMS

Стек складається з Jitsi Web, Prosody, Jicofo та Videobridge. У нього власна мережа й томи Docker. Його можна запускати й зупиняти окремо від LMS. Усі чотири образи використовують один закріплений реліз. [Офіційний реліз Jitsi](https://github.com/jitsi/docker-jitsi-meet/releases/tag/stable-11653)

## Локальний запуск

З кореня репозиторію в Linux або WSL виконайте:

```bash
bash docker/jitsi/init-env.sh
docker compose exec -T app composer install --no-interaction
docker compose exec -T app php bin/console doctrine:migrations:migrate --no-interaction
docker compose up -d --no-deps --wait app
docker compose --env-file .env.jitsi -f docker-compose.jitsi.yml up -d --wait
```

Відкрийте [локальний Jitsi Meet](http://localhost:18082). Ця адреса призначена для браузера на тій самій машині, де запущено Docker. За замовчуванням вебпорт і порт медіа опубліковано на loopback.

Призначений викладач обирає **Дисципліна → Ресурси дисципліни → Відеоконференція → Розпочати відеоконференцію**. LMS зберігає адресу кімнати та створює запис організатора в `jitsi_credentials` під час першого запуску. Далі вона використовує той самий запис і видає токен для конкретної кімнати. Jitsi показує назву дисципліни та ПІБ викладача з його профілю. [Авторизація токенами в Jitsi](https://jitsi.github.io/handbook/docs/devops-guide/token-authentication/)

Студент із групи дисципліни бачить **Приєднатися до конференції** після створення кімнати. Якщо ведучий ще не увійшов, Jitsi показує зал очікування. Jitsi також допускає гостей, які отримали пряме посилання на кімнату.

## Автоматичний деплой на stage

На stage `docker-compose.stage.yml` додає Jitsi до основного проєкту Compose. Запуск `app` також піднімає Jitsi і чекає на доступність XMPP через вебпроксі. Збережіть поточну назву проєкту `college-stage`, щоб продовжити використовувати його томи.

1. Налаштуйте окреме DNS-ім’я для Jitsi, HTTPS і проксі на `127.0.0.1:18082`. [Приклад Nginx із підтримкою WebSocket](nginx.example.conf)
2. Один раз виконайте `bash docker/jitsi/init-env.sh` від користувача деплою в корені репозиторію на stage. Скрипт створить локальні файли секретів і збереже наявні значення.
3. Додайте до кореневого `.env` на stage такі значення. Замініть домен і адресу власними. Якщо серверний скрипт передає Compose-файли через `-f`, додайте до його наявного списку `-f docker-compose.stage.yml`.

   ```dotenv
   COMPOSE_FILE=docker-compose.yml:docker-compose.stage.yml
   JITSI_PUBLIC_URL=https://meet-stage.example.com
   JITSI_UDP_BIND=0.0.0.0
   JITSI_ADVERTISE_IPS=203.0.113.10
   ```

4. Дозвольте і за потреби перенаправте через NAT `10000/udp` до Docker-хоста. Для нестандартного зовнішнього порту додайте його до `JITSI_ADVERTISE_IPS` у форматі `IP#порт`. [Офіційний посібник Jitsi для Docker](https://jitsi.github.io/handbook/docs/devops-guide/devops-guide-docker/)
5. Додайте змінну `STAGE_JITSI_URL` у GitHub Environment `stage` із тією самою HTTPS-адресою. Після SSH-деплою workflow перевірить публічну конфігурацію та XMPP Jitsi. Перевірте дзвінок із трьома учасниками з різних мереж, щоб підтвердити передачу медіа через Videobridge.

Ідентифікатори організаторів зберігаються в MySQL. Секрет підпису JWT у `.env.jitsi.auth` спільний для LMS і Prosody. Секрети Jicofo та Videobridge зберігаються в `.env.jitsi`.
