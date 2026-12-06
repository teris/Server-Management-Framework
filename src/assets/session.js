// Session-Informationen werden global als window.sessionInfo erwartet
let sessionTimer;
let warningShown = false;
let sessionDeadline = 0;

// Session-Timer initialisieren
function initSessionTimer() {
    if (!window.sessionInfo) return;
    sessionDeadline = Date.now() + window.sessionInfo.timeRemaining * 1000;
    updateSessionDisplay();
    // Timer jede Sekunde aktualisieren
    sessionTimer = setInterval(() => {
        window.sessionInfo.timeRemaining = Math.max(0, Math.ceil((sessionDeadline - Date.now()) / 1000));
        updateSessionDisplay();
        // Warnung bei 2 Minuten
        if (window.sessionInfo.timeRemaining <= 120 && !warningShown) {
            showSessionWarning();
            warningShown = true;
        }
        // Session abgelaufen
        if (window.sessionInfo.timeRemaining <= 0) {
            showSessionExpired();
        }
    }, 1000);
}

function updateSessionDisplay() {
    const timer = document.getElementById('sessionTimer');
    const timeDisplay = document.getElementById('timeRemaining');
    if (!timer || !timeDisplay) return;
    const minutes = Math.floor(window.sessionInfo.timeRemaining / 60);
    const seconds = window.sessionInfo.timeRemaining % 60;
    timeDisplay.textContent = `${minutes}:${seconds.toString().padStart(2, '0')}`;
    timer.classList.add('session-timer');
    timer.classList.remove('warning', 'danger');
    if (window.sessionInfo.timeRemaining <= 120) {
        timer.classList.add('warning');
    }
    if (window.sessionInfo.timeRemaining <= 60) {
        timer.classList.add('danger');
    }
}

function showSessionWarning() {
    const warning = document.getElementById('sessionWarning');
    const warningTime = document.getElementById('warningTime');
    if (warning && warningTime) {
        const minutes = Math.floor(window.sessionInfo.timeRemaining / 60);
        warningTime.textContent = `${minutes} Minute${minutes !== 1 ? 'n' : ''}`;
        warning.style.display = 'block';
        warning.onclick = () => {
            warning.style.display = 'none';
            extendSession();
        };
        setTimeout(() => {
            if (warning.style.display === 'block') {
                warning.style.display = 'none';
            }
        }, 10000);
    }
}

function showSessionExpired() {
    clearInterval(sessionTimer);
    const expired = document.getElementById('sessionExpired');
    if (expired) expired.style.display = 'flex';
    fetch('index.php?heartbeat=1', {headers: {'Accept': 'application/json'}})
        .then(async response => {
            if (!response.ok || response.redirected) throw new Error('Session abgelaufen');
            const result = await response.json();
            if (!result.success || result.remaining <= 0) throw new Error('Session abgelaufen');
            window.sessionInfo.timeRemaining = result.remaining;
            if (expired) expired.style.display = 'none';
            initSessionTimer();
        })
        .catch(() => { window.location.href = 'login.php'; });
}

let extendingSession = false;
let lastSessionExtension = Date.now();
function extendSession() {
    if (extendingSession || !window.sessionInfo) return;
    extendingSession = true;
    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=extend_session'
    }).then(async response => {
        const result = await response.json();
        if (!response.ok || !result.success) {
            if (response.status === 401) window.location.href = 'login.php';
            return;
        }
        window.sessionInfo.timeRemaining = result.remaining;
        window.sessionInfo.timeout = result.timeout;
        sessionDeadline = Date.now() + result.remaining * 1000;
        lastSessionExtension = Date.now();
        warningShown = false;
        updateSessionDisplay();
    }).catch(() => {
        if (typeof showNotification === 'function') showNotification('Sitzung konnte nicht verlängert werden', 'error');
    }).finally(() => { extendingSession = false; });
}

// Throttle real user activity; continuous mouse movement must not postpone it forever.
['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart'].forEach(event => {
    document.addEventListener(event, activity => {
        if (activity.isTrusted && Date.now() - lastSessionExtension >= 15000) extendSession();
    }, true);
});

document.addEventListener('DOMContentLoaded', initSessionTimer);
