# Захист ігрової бази від переповненого диска

26.10 диск сервера гри заповнився під час запису бази, і база Lumina та cross пошкодилась. Нижче — що поставити, щоб
це не повторилось, і як знайти, що саме з'їдає місце. Скрипти лише читають і попереджають; зупинка серверів — тільки якщо
ти сам увімкнеш `AUTO_STOP=1`.

## 1. disk_guard.sh — сторож диска (кожні 5 хв)

Дивиться вільне місце на дисках, де лежать `/export/dbf` (база гри), `/data` (сервери) і `/www/backup`.
- **≥ 85%** — попередження, **≥ 93%** — критично. Повідомлення приходить на сайт: червоний/жовтий банер угорі кожної
  сторінки адмінки, сповіщення в дзвіночку і лист на e-mail адміністраторів. Те саме повторюється не частіше разу на годину;
  коли місце звільнилось — приходить «back to normal», і банер зникає.
- **AUTO_STOP=1** (за замовчуванням вимкнено): на «критично» один раз чисто зупиняє server1, server2, cross тими самими
  командами, що `servman.sh` (спочатку ігрові лінії gs, потім ctrl/gate/query, база db — останньою, з очікуванням до 2 хв),
  щоб база встигла записатись до заповнення диска. Автоматично назад не вмикає: звільни місце, запусти сервери через
  `servman.sh`, потім `rm /var/lib/sam_disk_guard/stopped`.

Встановлення (на сервері гри):
```bash
mkdir -p /opt/sam && cp disk_guard.sh backup_check.sh /opt/sam/ && chmod +x /opt/sam/*.sh
# відкрий /opt/sam/disk_guard.sh і впиши SITE_URL та API_SECRET (той самий, що в game_export_roles.sh)
/opt/sam/disk_guard.sh                       # перевірка вручну
crontab -e
# */5 * * * *  /opt/sam/disk_guard.sh >> /var/log/sam_disk_guard.log 2>&1
```
Перевірити сповіщення без заповнення диска: `FAKE_DF='/dev/x 100 95 5 95% /export' /opt/sam/disk_guard.sh`
(прийде «критично» на сайт; потім просто запусти без FAKE_DF — прийде «back to normal»).

## 2. backup_check.sh — перевірка архіву (раз на добу)

aaPanel архівує `/export` щогодини о :30 у `/www/backup/path/export/path_export_YYYYMMDD_HHMMSS_*.tar.gz` (~80 МБ).
Скрипт бере найновіший, перевіряє, що він свіжий (до 2 год) і не битий (`gzip -t`), і для кожного
сервера запускає «сухий» прогін скрипта експорту (`game_export_roles.sh backup <архів>`): він розпаковує архів у тимчасову
папку, читає базу утилітою db лише на читання, рахує персонажів і прибирає за собою. Якщо персонажів менше 90% від
попередньої перевірки, архіву немає чи база не читається — критичне повідомлення в адмінку і на e-mail.
- `RETENTION=1` + `DRY_RUN=1`: лише показує в лозі, які старі архіви можна видалити, і скільки МБ це звільнить
  (лишаються всі за останні 48 год, по одному на день за 14 днів і по одному на тиждень за 8 тижнів). Видаляє тільки з `DRY_RUN=0`.
- **aaPanel теж видаляє старі копії** (налаштування «зберігати N копій» у завданні бекапу). При 55 копіях лишається
  лише ~55 год — денних і тижневих архівів не буде. Хочеш довшу історію — підніми в aaPanel кількість копій (наприклад 500)
  і ввімкни тут `RETENTION=1`, `DRY_RUN=0`. Інакше лиши `RETENTION=0`, і чистить лише aaPanel.
- Потрібно вдвічі більше вільного місця в `/tmp`, ніж займає база (як і для щогодинного експорту).

```bash
# в /opt/sam/backup_check.sh: ARCHIVE_GLOB (де лежать архіви), CHECKS (шляхи до скриптів експорту), SITE_URL, API_SECRET
crontab -e
# 50 3 * * *  /opt/sam/backup_check.sh >> /var/log/sam_backup_check.log 2>&1
```

## 3. Що могло заповнити диск і як перевірити

```bash
df -h                                                   # які диски заповнені
du -xh / --max-depth=2 2>/dev/null | sort -h | tail -25 # найбільші папки
du -xh /export --max-depth=3 2>/dev/null | sort -h | tail -15
journalctl --disk-usage                                 # системний журнал
ls -lhS /data/*/net/*/core* /data/*/game/core* 2>/dev/null | head   # core-файли падінь (servman ставить ulimit -c unlimited)
ls -lhS /data/*/net/*/log*.txt /data/*/game/log/* 2>/dev/null | head # логи ігрових процесів
du -sh /export/dbf/*/dblogs /export/dbf/backup /www/backup/path/export 2>/dev/null # журнали бази, бекапи, архіви
ls -lh /var/lib/mysql/*bin.* 2>/dev/null | tail       # бінлоги MySQL сайту
```
Найчастіші причини: core-файли після падінь (кожен — сотні МБ … ГБ), логи процесів (`log.txt` ростуть без кінця),
старі архіви/бекапи, журнали бази `dblogs`, бінлоги MySQL, тимчасові копії бази в `/tmp`.

## 4. Обмеження, які варто поставити

- **journald**: у `/etc/systemd/journald.conf` — `SystemMaxUse=500M`, потім `systemctl restart systemd-journald`.
- **Логи гри** — logrotate (`/etc/logrotate.d/sam-game`):
  ```
  /data/*/net/*/log*.txt /data/*/game/log/*.txt {
      daily
      rotate 7
      compress
      missingok
      notifempty
      copytruncate
      maxsize 200M
  }
  ```
- **core-файли**: прибирати старі, лишати 3 найновіші (cron раз на годину):
  ```
  0 * * * *  ls -1t /data/*/net/*/core* /data/*/game/core* 2>/dev/null | tail -n +4 | xargs -r rm -f
  ```
  Або взагалі вимкнути: у `servman.sh` замінити `ulimit -c unlimited` на `ulimit -c 0` (тоді при падінні не буде дампа для
  налагодження).
- **MySQL сайту** (якщо ввімкнені бінлоги): `binlog_expire_logs_seconds = 604800` (7 днів) у `my.cnf`, або разово
  `PURGE BINARY LOGS BEFORE NOW() - INTERVAL 7 DAY;`.
- **«Баласт»**: заздалегідь зайняти місце файлом і в аварії просто видалити його — одразу з'явиться 5 ГБ, щоб база могла
  дописатись і сервери чисто зупинились:
  ```bash
  fallocate -l 5G /export/ballast     # створити один раз
  rm /export/ballast                   # в аварії
  ```

## 5. Надовго

- Перенести `/export/dbf` (базу гри) на **окремий диск/розділ** (або LVM-том): тоді логи, архіви і `/tmp` не зможуть забрати
  в бази місце, а LVM дозволяє збільшити том без зупинки.
- Тримати **копію нічних архівів поза сервером** (інший сервер, S3/Backblaze через `rclone`, або `rsync` на домашній ПК):
  якщо диск сервера помре, архів на тому ж диску не допоможе.
  ```bash
  rclone copy /www/backup/path/export remote:sam-backups --max-age 48h      # приклад, після налаштування rclone config
  ```
