#!/bin/bash
# ================================================
# Imsyak Bot - Linux/VPS Start Script
# ================================================

echo "╔════════════════════════════════╗"
echo "║   🕌  IMSYAK BOT STARTER       ║"
echo "╚════════════════════════════════╝"

# Cek Node.js
if ! command -v node &> /dev/null; then
    echo "❌ Node.js tidak ditemukan. Install dulu:"
    echo "   curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -"
    echo "   sudo apt-get install -y nodejs"
    exit 1
fi

echo "✅ Node.js: $(node -v)"
echo "✅ NPM: $(npm -v)"

# Install dependencies jika belum
if [ ! -d "bot/node_modules" ]; then
    echo "📦 Installing dependencies..."
    cd bot && npm install --production && cd ..
    echo "✅ Dependencies installed"
fi

# Buat direktori yang diperlukan
mkdir -p data/auth
mkdir -p data/logs

# Pastikan file JSON ada
[ ! -f "data/config.json" ]    && echo '{"prefix":"!","ownerNumber":"","autoReply":true,"broadcastDaily":false,"broadcastTime":"04:00","defaultCity":"1301","botName":"Imsyak Bot"}' > data/config.json
[ ! -f "data/status.json" ]    && echo '{"status":"offline","timestamp":null}' > data/status.json
[ ! -f "data/logs.json" ]      && echo '[]' > data/logs.json
[ ! -f "data/groups.json" ]    && echo '[]' > data/groups.json
[ ! -f "data/schedules.json" ] && echo '[]' > data/schedules.json

# Set permissions
chmod 755 data/
chmod 644 data/*.json
chmod 600 data/.htaccess

echo ""
echo "Pilih cara menjalankan:"
echo "  1) Langsung (foreground - untuk testing)"
echo "  2) PM2 (background - untuk produksi)"
echo "  3) Nohup (background tanpa PM2)"
read -p "Pilihan [1/2/3]: " choice

case $choice in
    1)
        echo "▶️  Menjalankan bot (tekan Ctrl+C untuk stop)..."
        node bot/index.js
        ;;
    2)
        if ! command -v pm2 &> /dev/null; then
            echo "📦 Installing PM2..."
            npm install -g pm2
        fi
        pm2 delete imsyak-bot 2>/dev/null
        pm2 start ecosystem.config.js
        pm2 save
        pm2 startup
        echo "✅ Bot berjalan dengan PM2!"
        echo "   pm2 status      → cek status"
        echo "   pm2 logs imsyak-bot → lihat log"
        echo "   pm2 stop imsyak-bot → stop bot"
        ;;
    3)
        echo "▶️  Menjalankan dengan nohup..."
        nohup node bot/index.js > data/logs/bot.log 2>&1 &
        echo "✅ Bot berjalan di background (PID: $!)"
        echo "   tail -f data/logs/bot.log → lihat log"
        echo "   kill $! → stop bot"
        ;;
    *)
        echo "Pilihan tidak valid"
        exit 1
        ;;
esac
