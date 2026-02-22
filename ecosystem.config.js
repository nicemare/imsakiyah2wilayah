module.exports = {
    apps: [
        {
            name: 'imsyak-bot',
            script: './bot/index.js',
            cwd: './',
            watch: false,
            autorestart: true,
            restart_delay: 5000,
            max_restarts: 10,
            env: {
                NODE_ENV: 'production'
            },
            log_date_format: 'YYYY-MM-DD HH:mm:ss',
            error_file: './data/logs/pm2-error.log',
            out_file: './data/logs/pm2-out.log',
            merge_logs: true
        }
    ]
};
