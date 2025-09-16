// exam.js
document.addEventListener('DOMContentLoaded', () => {
    const examForm = document.getElementById('examForm');
    let violationCount = 0;
    const MAX_VIOLATIONS = 3;

    // Enter full-screen mode
    function enterFullscreen() {
        document.documentElement.requestFullscreen().catch(err => {
            console.error('Failed to enter fullscreen:', err);
            showViolationMessage('Please enable fullscreen mode to start the exam.');
        });
    }
    enterFullscreen();

    // Re-enter full-screen if the user exits
    document.addEventListener('fullscreenchange', () => {
        if (!document.fullscreenElement) {
            showViolationMessage('Full-screen mode is required for the exam!');
            logViolation('fullscreen_exit');
            violationCount++;
            checkViolationLimit();
            enterFullscreen();
        }
    });

    // Prevent tab switching
    window.onblur = () => {
        showViolationMessage('Tab switching detected! This violation has been logged.');
        logViolation('tab_switch');
        violationCount++;
        checkViolationLimit();
    };

    // Disable right-click
    document.oncontextmenu = (e) => {
        showViolationMessage('Right-click is disabled during the exam.');
        logViolation('right_click');
        violationCount++;
        checkViolationLimit();
        e.preventDefault();
        return false;
    };

    // Disable keyboard shortcuts (Ctrl, Alt, Escape, F12, etc.)
    document.onkeydown = (e) => {
        const blockedKeys = ['Control', 'Alt', 'Escape', 'F12', 'PrintScreen'];
        if (e.ctrlKey || e.altKey || blockedKeys.includes(e.key)) {
            showViolationMessage('Keyboard shortcuts are disabled during the exam.');
            logViolation('keyboard_shortcut');
            violationCount++;
            checkViolationLimit();
            e.preventDefault();
            return false;
        }
    };

    // Detect screen-sharing or multiple monitors
    function checkScreenIntegrity() {
        if (window.screen.width !== window.innerWidth || window.screen.height !== window.innerHeight) {
            showViolationMessage('Screen size mismatch detected (possible screen sharing)!');
            logViolation('screen_sharing');
            violationCount++;
            checkViolationLimit();
        }
    }
    checkScreenIntegrity();
    setInterval(checkScreenIntegrity, 5000); // Check periodically

    // Timer logic
    let timeLeft = parseInt(document.querySelector('input[name="exam_id"]').dataset.duration || 3600, 10);
    const timerDisplay = document.getElementById('timer');
    let timerInterval;

    function startTimer() {
        timerInterval = setInterval(() => {
            let hours = Math.floor(timeLeft / 3600);
            let minutes = Math.floor((timeLeft % 3600) / 60);
            let seconds = timeLeft % 60;
            timerDisplay.textContent = `Time Left: ${hours}:${minutes < 10 ? '0' : ''}${minutes}:${seconds < 10 ? '0' : ''}${seconds}`;
            if (timeLeft <= 0) {
                clearInterval(timerInterval);
                submitExam();
            }
            timeLeft--;
        }, 1000);
    }
    startTimer();

    // Feedback validation and exam submission
    window.submitExam = function() {
        const feedback = document.getElementById('feedback').value;
        if (feedback.length < 25) {
            showViolationMessage('Feedback must be at least 25 characters long.');
            return;
        }
        if (examForm) {
            examForm.submit();
        }
    };

    // Violation handling
    function showViolationMessage(message) {
        const messageDiv = document.querySelector('.proctoring-message');
        if (messageDiv) {
            messageDiv.querySelector('p').textContent = message;
            messageDiv.style.display = 'block';
            setTimeout(() => messageDiv.style.display = 'none', 3000);
        }
    }

    function logViolation(type) {
        const examId = new URLSearchParams(window.location.search).get('exam_id');
        const userId = window.currentUserId || 0;
        fetch('../user/log_violation.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `user_id=${userId}&exam_id=${examId}&violation_type=${type}`
        }).catch(err => console.error('Failed to log violation:', err));
    }

    function checkViolationLimit() {
        if (violationCount >= MAX_VIOLATIONS) {
            showViolationMessage('Too many violations! Exam will be submitted.');
            setTimeout(submitExam, 2000);
        }
    }
});