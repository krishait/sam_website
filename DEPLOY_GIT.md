# Оновлення сайту з GitHub (git-деплой)

Замість zip-архівів сайт на сервері — це git-копія приватного репозиторію на GitHub.
Оновлення однією командою:

```bash
sudo bash /www/wwwroot/sam_v3/bin/update.sh
```

Що робить `bin/update.sh`:

1. Бекап: номер поточної версії + `mysqldump` бази сайту (`db` з `config/config.php`) у `/www/backup/sam_v3/<дата>/`
   (зберігаються останні 10).
2. `git fetch` і перехід на `origin/main` (або на вказаний тег / коміт / гілку).
3. `php -l` усіх змінених PHP-файлів.
4. Нові `sql_*.sql` виконуються самі, по одному разу. Що вже виконано — записано в таблиці `schema_migrations`.
   При першому запуску всі наявні `sql_*.sql` позначаються як уже виконані (без запуску).
5. `chown -R www:www storage public/uploads`, очищення кешу `storage/cache`, reload php-fpm (скидає opcache).
6. Якщо щось впало — код повертається на попередню версію, і скрипт пише, що саме сталося.

Паролі з `config.php` нікуди не виводяться: скрипт кладе їх у тимчасовий файл (права 600) і видаляє його в кінці.
Файли `config/config.php`, `config/config.server.php`, `storage/*`, `public/uploads/*`, `public/assets/download/`,
`dev/` у git не потрапляють і git їх не чіпає.

---

## 1. Ключ доступу сервера до GitHub (один раз)

Сервер отримує ключ **лише для читання** одного репозиторію (deploy key). Усе — від root (SSH або «Термінал» в aaPanel).

```bash
ssh-keygen -t ed25519 -N "" -C "snmo.fun deploy" -f /root/.ssh/sam_v3_deploy
cat >> /root/.ssh/config <<'EOF'
Host github-sam_v3
    HostName github.com
    User git
    IdentityFile /root/.ssh/sam_v3_deploy
    IdentitiesOnly yes
EOF
chmod 600 /root/.ssh/config
cat /root/.ssh/sam_v3_deploy.pub
```

Скопіюйте рядок, який вивела остання команда (`ssh-ed25519 AAAA... snmo.fun deploy`).
GitHub → ваш репозиторій → **Settings → Deploy keys → Add deploy key**: Title `snmo.fun`, вставити ключ,
галочку **Allow write access НЕ ставити** → Add key.

Перевірка:

```bash
ssh -T github-sam_v3      # відповідь: "Hi <repo>! You've successfully authenticated..."
```

## 2. Перетворення живої папки на git-копію (один раз)

Нічого не видаляється: `config.php`, завантаження, `storage` і все інше, чого немає в git, лишаються на місці.
Робіть це, коли на сервері вже залита остання версія і всі `sql_*.sql` виконані.

```bash
cd /www/wwwroot/sam_v3
# 0) повний бекап папки (про всяк випадок)
mkdir -p /www/backup/sam_v3
tar czf /www/backup/sam_v3/before_git_$(date +%Y%m%d_%H%M).tar.gz --exclude=public/assets/download -C /www/wwwroot sam_v3

# 1) git поверх наявних файлів (файли не змінюються)
git config --global --add safe.directory /www/wwwroot/sam_v3
git init
git remote add origin github-sam_v3:<ваш-логін>/<назва-репо>.git
git fetch origin
git update-ref refs/heads/main origin/main
git symbolic-ref HEAD refs/heads/main
git reset -q                    # git дізнається про версію з GitHub, файли на диску ті самі

# 2) подивитися, чим сервер відрізняється від GitHub
git status --short | head -50
```

У списку `M` — файл на сервері інший, ніж у GitHub; `D` — файлу на сервері ще немає (нове з GitHub);
`??` — файл є лише на сервері (його git не чіпатиме). Якщо `M`-файли — це просто старіші версії, беремо версію з GitHub:

```bash
git checkout -- .               # записати файли з GitHub (тільки ті, що є в git)
bash bin/update.sh --init       # створити schema_migrations, усі sql_*.sql = вже виконані
bash bin/update.sh --status     # має показати версію і порожній список SQL
chown -R www:www storage public/uploads
```

Після цього відкрийте сайт і перевірте головну, вхід, адмінку.
Якщо на сервері була папка `dev/` — її можна видалити (`rm -rf dev`), на сайті вона не потрібна.

## 3. Щоденна робота

На ПК (папка `C:\sam\server\www\wwwroot\sam_v3`):

```powershell
git push
```

На сервері:

```bash
sudo bash /www/wwwroot/sam_v3/bin/update.sh
```

Інші команди:

| Команда | Що робить |
|---|---|
| `bin/update.sh` | оновити до `origin/main` |
| `bin/update.sh v2026.11.26` | оновити до тегу (на ПК: `git tag v2026.11.26; git push --tags`) або коміту |
| `bin/update.sh --status` | поточна версія, ще не виконані SQL, список бекапів |
| `bin/update.sh --rollback` | повернути код на версію до останнього оновлення (база не чіпається) |
| `bin/update.sh --rollback --with-db` | те саме + відновити базу з дампу, зробленого перед оновленням (спитає `YES`; усе, що записалося в базу після оновлення, зникне) |
| `bin/update.sh --force` | оновити, навіть якщо файли з git правили прямо на сервері (ці правки пропадуть; копія — у `local_changes.diff` бекапу) |

Нові SQL: просто додайте файл `sql_<назва>.sql` у корінь репозиторію і закомітьте — `update.sh` виконає його один раз.
Уже виконаний файл повторно не запускається; якщо його змінити, скрипт лише попередить. Для змін — новий файл.
SQL виконується від користувача з `db` у `config.php`. Якщо в нього немає прав CREATE/ALTER/INDEX/DROP, додайте в
`config.php` окремий блок `'deploy_db' => ['user' => '...', 'pass' => '...']` — скрипт візьме його.

Після `update.sh` у `git status` буде «HEAD detached at ...» — це нормально: сервер стоїть точно на потрібному коміті.
Нічого не правте на сервері у файлах з git — тільки на ПК, потім `git push` і `update.sh`.

Налаштування (змінні середовища, необов'язково): `SAM_BACKUP_DIR` (типово `/www/backup/sam_v3`), `SAM_KEEP_BACKUPS` (10),
`SAM_WEB_USER` (`www`), `SAM_BRANCH` (`main`).
