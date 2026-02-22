import makeWASocket, {
    DisconnectReason,
    useMultiFileAuthState,
    fetchLatestBaileysVersion
} from '@whiskeysockets/baileys';
import pino from 'pino';
import { Boom } from '@hapi/boom';
import fs from 'fs';
import path from 'path';
import axios from 'axios';
import cron from 'node-cron';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// Status file for PHP dashboard
const STATUS_FILE = path.join(__dirname, '..', 'data', 'status.json');
const QR_FILE = path.join(__dirname, '..', 'data', 'qr.txt');
const GROUPS_FILE = path.join(__dirname, '..', 'data', 'groups.json');
const SCHEDULE_FILE = path.join(__dirname, '..', 'data', 'schedules.json');
const LOG_FILE = path.join(__dirname, '..', 'data', 'logs.json');
const CONFIG_FILE = path.join(__dirname, '..', 'data', 'config.json');

// Ensure data directory exists
const dataDir = path.join(__dirname, '..', 'data');
if (!fs.existsSync(dataDir)) fs.mkdirSync(dataDir, { recursive: true });

// Logger
const logger = pino({ level: 'silent' });

// Load config
function loadConfig() {
    try {
        if (fs.existsSync(CONFIG_FILE)) {
            return JSON.parse(fs.readFileSync(CONFIG_FILE, 'utf8'));
        }
    } catch (e) { }
    return {
        prefix: '!',
        ownerNumber: '',
        autoReply: true,
        broadcastDaily: false,
        broadcastTime: '04:00',
        defaultCity: '1301',
        botName: 'Imsyak Bot'
    };
}

// Save status
function saveStatus(status) {
    const config = loadConfig();
    const data = {
        status,
        timestamp: new Date().toISOString(),
        config
    };
    fs.writeFileSync(STATUS_FILE, JSON.stringify(data, null, 2));
}

// Add log
function addLog(type, message, number = '') {
    let logs = [];
    try {
        if (fs.existsSync(LOG_FILE)) {
            logs = JSON.parse(fs.readFileSync(LOG_FILE, 'utf8'));
        }
    } catch (e) { }

    logs.unshift({
        type,
        message,
        number,
        timestamp: new Date().toISOString()
    });

    // Keep only last 100 logs
    if (logs.length > 100) logs = logs.slice(0, 100);
    fs.writeFileSync(LOG_FILE, JSON.stringify(logs, null, 2));
}

// Fetch prayer times
async function getPrayerTimes(cityId, date = null) {
    try {
        const dateStr = date || new Date().toLocaleDateString('id-ID', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric'
        }).replace(/\//g, '-');

        const [day, month, year] = dateStr.split('-');
        const url = `https://api.myquran.com/v2/sholat/jadwal/${cityId}/${year}/${month}/${day}`;
        const response = await axios.get(url, { timeout: 10000 });

        if (response.data && response.data.data) {
            return response.data.data;
        }
    } catch (error) {
        console.error('Error fetching prayer times:', error.message);
    }
    return null;
}

// Fetch imsak schedule (monthly)
async function getImsakSchedule(cityId, year, month) {
    try {
        const url = `https://api.myquran.com/v2/sholat/jadwal/${cityId}/${year}/${month}`;
        const response = await axios.get(url, { timeout: 10000 });

        if (response.data && response.data.data) {
            return response.data.data;
        }
    } catch (error) {
        console.error('Error fetching imsak schedule:', error.message);
    }
    return null;
}

// Get city list
async function getCityList() {
    try {
        const response = await axios.get('https://api.myquran.com/v2/sholat/kota/semua', { timeout: 10000 });
        if (response.data && response.data.data) {
            return response.data.data;
        }
    } catch (error) { }
    return [];
}

// Format prayer times message
function formatPrayerMessage(data, cityName = '') {
    if (!data || !data.jadwal) return null;

    const jadwal = data.jadwal;
    const lokasi = data.lokasi || cityName;
    const tanggal = jadwal.tanggal || data.tanggal;

    return `🕌 *JADWAL SHOLAT*
📍 ${lokasi}
📅 ${tanggal}

🌙 Imsak    : ${jadwal.imsak || '-'}
🌄 Subuh    : ${jadwal.subuh || '-'}
🌆 Maghrib  : ${jadwal.maghrib || '-'}

_Sumber: bimasislam.kemenag.go.id_`;
}

// Format imsak monthly
function formatImsakMonthly(data) {
    if (!data || !data.jadwal) return null;

    const lokasi = data.lokasi;
    const jadwals = data.jadwal;

    let msg = `🌙 *JADWAL IMSAK & SUBUH*\n📍 ${lokasi}\n\n`;
    msg += `${'TGL'.padEnd(5)} ${'IMSAK'.padEnd(8)} ${'SUBUH'.padEnd(8)}\n`;
    msg += `${'─'.repeat(25)}\n`;

    jadwals.forEach(j => {
        const tgl = j.tanggal.split(', ')[0];
        msg += `${tgl.padEnd(5)} ${(j.imsak || '-').padEnd(8)} ${(j.subuh || '-').padEnd(8)}\n`;
    });

    msg += `\n_Sumber: bimasislam.kemenag.go.id_`;
    return msg;
}

// Main bot function
async function startBot() {
    saveStatus('connecting');

    const { state, saveCreds } = await useMultiFileAuthState(
        path.join(__dirname, '..', 'data', 'auth')
    );

    const { version } = await fetchLatestBaileysVersion();

    const sock = makeWASocket({
        version,
        logger,
        auth: state,
        printQRInTerminal: false,
        browser: ['Imsyak Bot', 'Chrome', '1.0.0'],
        generateHighQualityLinkPreview: false,
        syncFullHistory: false
    });

    // QR Code handler
    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            // Save QR for PHP to display
            fs.writeFileSync(QR_FILE, qr);
            saveStatus('qr');
            console.log('QR Code generated, scan via web dashboard');
        }

        if (connection === 'close') {
            const shouldReconnect = (lastDisconnect?.error instanceof Boom) &&
                lastDisconnect?.error?.output?.statusCode !== DisconnectReason.loggedOut;

            if (shouldReconnect) {
                saveStatus('reconnecting');
                addLog('warn', 'Koneksi terputus, mencoba reconnect...');
                setTimeout(() => startBot(), 5000);
            } else {
                saveStatus('disconnected');
                addLog('error', 'Bot terputus dan memerlukan scan ulang QR');
                // Clear auth if logged out
                if (lastDisconnect?.error?.output?.statusCode === DisconnectReason.loggedOut) {
                    const authDir = path.join(__dirname, '..', 'data', 'auth');
                    if (fs.existsSync(authDir)) {
                        fs.rmSync(authDir, { recursive: true });
                    }
                    if (fs.existsSync(QR_FILE)) fs.unlinkSync(QR_FILE);
                }
                setTimeout(() => startBot(), 3000);
            }
        }

        if (connection === 'open') {
            saveStatus('connected');
            if (fs.existsSync(QR_FILE)) fs.unlinkSync(QR_FILE);
            addLog('success', 'Bot terhubung ke WhatsApp!');
            console.log('Bot connected!');

            // Save groups
            await updateGroups(sock);
        }
    });

    // Save credentials
    sock.ev.on('creds.update', saveCreds);

    // Message handler
    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;

        for (const msg of messages) {
            if (!msg.message || msg.key.fromMe) continue;

            const config = loadConfig();
            if (!config.autoReply) continue;

            const from = msg.key.remoteJid;
            const isGroup = from.endsWith('@g.us');
            const body = msg.message?.conversation ||
                msg.message?.extendedTextMessage?.text ||
                msg.message?.imageMessage?.caption || '';

            const sender = msg.key.participant || from;
            const senderName = msg.pushName || sender.split('@')[0];

            if (!body.startsWith(config.prefix)) continue;

            const args = body.slice(config.prefix.length).trim().split(/\s+/);
            const command = args.shift().toLowerCase();

            addLog('message', `[${command}] dari ${senderName}`, sender);

            try {
                await handleCommand(sock, from, sender, senderName, command, args, config, isGroup);
            } catch (err) {
                console.error('Error handling command:', err);
                await sock.sendMessage(from, { text: '❌ Terjadi kesalahan, coba lagi nanti.' });
            }
        }
    });

    // Group update handler
    sock.ev.on('group-participants.update', async () => {
        await updateGroups(sock);
    });

    // Setup cron for daily broadcast
    setupCronJobs(sock);

    return sock;
}

async function handleCommand(sock, from, sender, senderName, command, args, config, isGroup) {
    switch (command) {
        case 'sholat':
        case 'jadwal': {
            let cityId = args[0] || config.defaultCity;

            // Check if it's a city name search
            if (isNaN(cityId)) {
                const cities = await getCityList();
                const found = cities.find(c =>
                    c.lokasi.toLowerCase().includes(cityId.toLowerCase())
                );
                if (!found) {
                    await sock.sendMessage(from, {
                        text: `❌ Kota tidak ditemukan. Gunakan: ${config.prefix}kota <nama kota>`
                    });
                    return;
                }
                cityId = found.id;
            }

            const data = await getPrayerTimes(cityId);
            if (!data) {
                await sock.sendMessage(from, { text: '❌ Gagal mengambil data jadwal sholat.' });
                return;
            }

            const msg = formatPrayerMessage(data);
            await sock.sendMessage(from, { text: msg });
            break;
        }

        case 'imsak': {
            const now = new Date();
            let cityId = args[0] || config.defaultCity;

            if (isNaN(cityId)) {
                const cities = await getCityList();
                const found = cities.find(c =>
                    c.lokasi.toLowerCase().includes(cityId.toLowerCase())
                );
                if (found) cityId = found.id;
            }

            const data = await getImsakSchedule(cityId, now.getFullYear(), now.getMonth() + 1);
            if (!data) {
                await sock.sendMessage(from, { text: '❌ Gagal mengambil jadwal imsak.' });
                return;
            }

            const msg = formatImsakMonthly(data);
            await sock.sendMessage(from, { text: msg });
            break;
        }

        case 'kota':
        case 'cari': {
            if (!args[0]) {
                await sock.sendMessage(from, { text: `Gunakan: ${config.prefix}kota <nama kota>` });
                return;
            }

            const cities = await getCityList();
            const query = args.join(' ').toLowerCase();
            const found = cities.filter(c => c.lokasi.toLowerCase().includes(query)).slice(0, 10);

            if (!found.length) {
                await sock.sendMessage(from, { text: '❌ Kota tidak ditemukan.' });
                return;
            }

            let msg = `🔍 *Hasil Pencarian: "${args.join(' ')}"*\n\n`;
            found.forEach(c => {
                msg += `• ${c.lokasi} (ID: ${c.id})\n`;
            });
            msg += `\n_Gunakan: ${config.prefix}sholat <ID>_`;

            await sock.sendMessage(from, { text: msg });
            break;
        }

        case 'hari': {
            const cityId = args[0] || config.defaultCity;
            const offset = parseInt(args[1]) || 0;

            const targetDate = new Date();
            targetDate.setDate(targetDate.getDate() + offset);
            const dateStr = targetDate.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            }).replace(/\//g, '-');

            const data = await getPrayerTimes(cityId, dateStr);
            if (!data) {
                await sock.sendMessage(from, { text: '❌ Gagal mengambil data.' });
                return;
            }

            const msg = formatPrayerMessage(data);
            await sock.sendMessage(from, { text: msg });
            break;
        }

        case 'help':
        case 'menu': {
            const prefix = config.prefix;
            const msg = `🕌 *${config.botName}*
_Bot Jadwal Sholat & Imsak_

📋 *PERINTAH:*

${prefix}sholat [id_kota] - Jadwal sholat hari ini
${prefix}imsak [id_kota] - Jadwal imsak bulan ini
${prefix}kota <nama> - Cari ID kota
${prefix}hari [id_kota] [+/-hari] - Jadwal hari tertentu
${prefix}menu - Tampilkan menu ini

📍 *Contoh:*
${prefix}sholat 1301 (Jakarta)
${prefix}sholat 1638 (Surabaya)
${prefix}kota bandung
${prefix}hari 1301 +1 (besok)

_Bot ini menggunakan data dari bimasislam.kemenag.go.id_`;

            await sock.sendMessage(from, { text: msg });
            break;
        }

        default:
        // Silently ignore unknown commands
    }
}

async function updateGroups(sock) {
    try {
        const groups = await sock.groupFetchAllParticipating();
        const groupList = Object.values(groups).map(g => ({
            id: g.id,
            name: g.subject,
            size: g.size || g.participants?.length || 0
        }));
        fs.writeFileSync(GROUPS_FILE, JSON.stringify(groupList, null, 2));
    } catch (e) { }
}

function setupCronJobs(sock) {
    // Check every minute for scheduled broadcasts
    cron.schedule('* * * * *', async () => {
        const config = loadConfig();
        if (!config.broadcastDaily) return;

        const now = new Date();
        const currentTime = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;

        if (currentTime !== config.broadcastTime) return;

        // Load schedules (groups to broadcast to)
        let schedules = [];
        try {
            if (fs.existsSync(SCHEDULE_FILE)) {
                schedules = JSON.parse(fs.readFileSync(SCHEDULE_FILE, 'utf8'));
            }
        } catch (e) { }

        for (const schedule of schedules) {
            if (!schedule.enabled) continue;

            const data = await getPrayerTimes(schedule.cityId || config.defaultCity);
            if (!data) continue;

            const msg = formatPrayerMessage(data);
            try {
                await sock.sendMessage(schedule.groupId, { text: msg });
                addLog('broadcast', `Broadcast ke ${schedule.groupName}`, schedule.groupId);
            } catch (e) {
                addLog('error', `Gagal broadcast ke ${schedule.groupName}`, schedule.groupId);
            }
        }
    });
}

// Start the bot
console.log('Starting Imsyak WhatsApp Bot...');
startBot().catch(console.error);
