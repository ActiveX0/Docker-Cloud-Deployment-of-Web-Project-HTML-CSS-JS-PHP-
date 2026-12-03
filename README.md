# StockPilot - Small Shop Inventory Monitoring and Restocking AI Agent using Telegram Bot

Group members: **Syed Mehtab Rizvi (INFT231102076)** and **Bilal Ahmad (INFT231102084)**.

## What the project actually does

- PHP + SQLite inventory dashboard: add items, record sales, receive stock, view activity.
- Predictive restocking: weighted recent sales (7-day and 30-day demand), lead time, and demand-variation safety stock. Suggested order covers supplier lead time plus seven extra days. This is a transparent forecast, not a claim that an LLM trained a model.
- Telegram bot: natural questions such as "How many mice?", "Why reorder keyboards?", "Show sales", "What items are low?"; `/stock`, `/low`, `/restock`, `/sales`, `/help`, `/id`; automatic changed-low-stock alerts about every five minutes.
- Optional OpenAI-compatible chat API for extra questions; deterministic inventory responses work with no paid AI service. If enabled, current inventory facts are sent to the chosen provider. No LLM is needed for the assignment demonstration.
- Four sample products and 30 days of clearly labelled demonstration sales history are inserted once on first launch. Actual new sales are recorded separately. Persistent SQLite data is held in a Docker volume.

## Architecture

Browser -> EC2 public IP port 80 -> `web` PHP/Apache container -> SQLite Docker volume.

Telegram -> Telegram servers -> `bot` PHP long-polling container -> same SQLite volume. The bot makes outbound HTTPS requests and needs no public webhook or extra port. `/api.php?action=health` is the public backend health URL; normal inventory endpoints require login.

## 1. Local Docker run (your Ubuntu 26.04 WSL)

**One-click option:** Extract the ZIP and double-click `Start-StockPilot.cmd` on Windows. It uses **Ubuntu-26.04 WSL** and copies the project into `~/inventory-agent` on first launch. It generates an admin password and displays it once; save it. To put a clickable shortcut on your Windows desktop, double-click `Create-Desktop-Shortcut.cmd` in the same extracted folder. Keep that folder in its location so the shortcut target remains valid. Someone without Ubuntu WSL can use the same launcher if they have **Docker Desktop** installed and running; it falls back to Windows Docker automatically. On any other Linux host, run `bash start-stockpilot.sh` from the project folder.

For manual setup, extract the ZIP in Windows Downloads, then open Ubuntu WSL. Copy the project into the WSL filesystem for faster Docker builds (substitute your Windows username):

```bash
cp -r /mnt/c/Users/<WINDOWS-USERNAME>/Downloads/inventory-agent ~/
cd ~/inventory-agent
docker info
docker compose version
cp .env.example .env
nano .env
docker compose up -d --build
docker compose ps
```

If `docker compose version` is unavailable, install the Compose plugin using your Docker installation's official Ubuntu instructions (for Docker's apt repository, `sudo apt-get update && sudo apt-get install docker-compose-plugin`). If `docker info` cannot contact the daemon, start your existing WSL Docker service (`sudo systemctl start docker` if systemd is enabled) and retry. Set `ADMIN_PASSWORD` to a unique password of at least 12 characters. The Telegram fields may be empty for the initial local run. Visit **http://localhost/** from your Windows browser for the dashboard and **http://localhost/api.php?action=health** for the backend. If port 80 is occupied, change `80:80` in `compose.yaml` to `8080:80` for local testing, then visit `http://localhost:8080/`. Change it back to `80:80` before transfer to EC2. Capture `Dockerfile`, build output, `docker compose ps`, dashboard and health response screenshots.

## 2. Create AWS EC2

1. AWS console -> EC2 -> **Launch instance**. Name `stockpilot-group`. Choose **Amazon Linux 2023, 64-bit x86**; use an instance with around **2 GB RAM** if your student credit allows (for example, `t3.small`; check your region's current price before launch). Choose 12 GB or more EBS. Create/download a **new RSA `.pem` key** and keep it private.
2. Network settings: enable **auto-assign public IPv4**. Security group inbound: **SSH TCP 22 from My IP**, **HTTP TCP 80 from Anywhere IPv4**. Keep outbound allowed so Docker and Telegram can connect. You do not need port 8080 or a database port.
3. Launch, wait for `Running` and `2/2 checks passed`, then copy the **Public IPv4 address**. Take real screenshots of instance configuration, security group, and instance details. Public IP can change if you stop and start the instance; recheck links before submission.

## 3. Transfer from WSL and build on EC2

Copy your EC2 key from Windows Downloads into WSL and restrict its permissions. Replace `<WINDOWS-USERNAME>`, `<YOUR-KEY.pem>` and `<PUBLIC-IP>` with your values. Run these in **Ubuntu WSL** from your home folder. The `scp` command transfers your own source folder (not the local Docker image), then EC2 builds the same image:

```bash
mkdir -p ~/.ssh
cp /mnt/c/Users/<WINDOWS-USERNAME>/Downloads/<YOUR-KEY.pem> ~/.ssh/shop-key.pem
chmod 600 ~/.ssh/shop-key.pem
cd ~
scp -i ~/.ssh/shop-key.pem -r inventory-agent ec2-user@<PUBLIC-IP>:~/
ssh -i ~/.ssh/shop-key.pem ec2-user@<PUBLIC-IP>
```

On the EC2 SSH terminal:

```bash
sudo dnf update -y
sudo dnf install -y docker curl
sudo systemctl enable --now docker
sudo usermod -aG docker ec2-user
mkdir -p ~/.docker/cli-plugins
curl -fL https://github.com/docker/compose/releases/latest/download/docker-compose-linux-x86_64 -o ~/.docker/cli-plugins/docker-compose
chmod +x ~/.docker/cli-plugins/docker-compose
```

**Exit SSH and reconnect** to apply the Docker group membership. Then:

```bash
cd ~/inventory-agent
cp .env.example .env
nano .env
chmod 600 .env
docker compose version
docker compose config --quiet
docker compose up -d --build
docker compose ps
curl -f http://localhost/api.php?action=health
```

Set the same strong `ADMIN_PASSWORD` in `.env`. The default package has no bot token. Never photograph `.env` with a real token/password or paste credentials in the submitted PDF. Open **http://<PUBLIC-IP>/** and **http://<PUBLIC-IP>/api.php?action=health** from another network. Sign in and test a sale and stock receipt. `docker compose logs --tail=60 web bot` helps diagnose problems.

If `docker compose up` reports permission denied, check that you reconnected after `usermod`. If Docker build fails for lack of memory, choose a 2 GB instance. If the page times out, verify HTTP port 80 on the EC2 security group and the public IP. A browser may label plain HTTP as insecure; use a domain with HTTPS before entering any real business data.

## 4. Connect the real Telegram bot

1. In Telegram talk to **@BotFather**, create a bot with `/newbot`, and keep its token secret.
2. On EC2 run `cd ~/inventory-agent && nano .env`. Enter `TELEGRAM_BOT_TOKEN=...`, leave `TELEGRAM_ALLOWED_CHAT_ID=` blank, and restart: `docker compose up -d --force-recreate bot`.
3. Send `/id` to your bot in Telegram. Copy the number it replies with (for a group, add the bot to the group and send `/id` there). Set `TELEGRAM_ALLOWED_CHAT_ID=<number>` in the same `.env`. Restart the bot again.
4. Ask `How many mice?`, `Why reorder keyboards?`, `Show sales`, `/restock`. Record a sale from the dashboard, then ask again. Wait up to five minutes for an automatic low-stock alert after a change. Telegram privacy mode in groups may restrict which ordinary text messages reach a bot; a private chat is simplest.

If you want optional LLM replies, set **all three** `LLM_API_URL` (full HTTPS chat-completions endpoint), `LLM_MODEL`, and `LLM_API_KEY` in `.env`, then recreate the bot. LLM use sends current inventory quantities to that service. The built-in shop intents and forecasting operate without those variables. Do not claim that an LLM generated the demand forecast.

## 5. Final PDF submission checklist

Your assignment requires a **single final PDF named with your actual Group ID**, for example `Group-1.pdf`. Your group ID has not been provided, so replace it with your real ID. Include:

Open `deployment/Submission_Builder.html` on Windows, fill your real Group ID and both live URLs, load your own screenshots, then use **Print / Save as PDF**. The builder stays offline; it refuses to print while required evidence is missing.

1. Title, topic, both names and registration numbers; frontend **http://<PUBLIC-IP>/** and backend **http://<PUBLIC-IP>/api.php?action=health**. Click both links on a device outside EC2.
2. Original `Dockerfile` screenshot and terminal screenshots of the successful build and both running containers.
3. EC2 launch configuration, inbound security group ports, public IP, and SSH connection screenshot.
4. Ubuntu WSL `scp` transfer and EC2 `docker compose up -d --build` and `docker compose ps` screenshots.
5. Browser address bar with public frontend URL and working dashboard; backend health JSON URL; Telegram bot conversation demonstrating the live stock update. Blur any credential/token and don't submit screenshots from another group.

Keep the instance **running until grading**. EC2 and public IPv4 may be billed; monitor AWS Billing and stop/delete resources when no longer needed. **Do not use `docker compose down -v`** unless you intentionally want to delete inventory data. Back up the volume/database before removing the instance.

## 6. Quick viva cheat sheet

| Question | Concise answer |
| --- | --- |
| What is the project? | A PHP inventory dashboard with demand-based reorder suggestions and a Telegram assistant. |
| Where is the frontend? | HTML, CSS, JS served on AWS EC2 by the PHP/Apache Docker container at `/`. |
| Where is the backend? | PHP API at `/api.php`; public health endpoint at `/api.php?action=health`. |
| What is Docker doing? | Image packages PHP, Apache, SQLite extension and app; Compose runs web and bot services with a persistent volume. |
| How does Telegram work? | Separate PHP worker uses Telegram long polling and reads the shared inventory database; only the allowed chat can query shop data. |
| How is restocking calculated? | Forecast daily demand from sales, multiply by supplier lead days, add safety stock, compare to current quantity, suggest a target order. |
| Where is data stored? | SQLite in the persistent Docker volume `inventory_data`. |
| Why no webhook/domain? | Long polling needs only outbound HTTPS from EC2 to Telegram, so the bot works with a public EC2 IP and no HTTPS domain. |
| How is it secured? | Admin password and session for dashboard, CSRF token for updates, allowed Telegram chat ID, secrets only in server `.env`; use HTTPS for real data. |
| What is the AI part? | Predictive, data-based restocking plus conversational product intents; optional compatible LLM adds open-ended grounded responses. |

Useful commands: `docker compose ps`, `docker compose logs -f bot`, `docker compose up -d --build`, `docker compose restart bot`, `curl http://localhost/api.php?action=health`.
