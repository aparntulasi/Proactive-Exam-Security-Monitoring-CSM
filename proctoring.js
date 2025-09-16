let audioViolationCount = 0;
let videoViolationCount = 0;
const VOLUME_THRESHOLD = 50;
const VIOLATION_LIMIT = 3;

function incrementGlobalViolationCount(type) {
    window.violationCount = (window.violationCount || 0) + 1;
    showProctoringMessage(`${type.replace('_', ' ')} detected! Violation logged.`);
    if (window.violationCount >= VIOLATION_LIMIT) {
        alert("Too many violations! Exam terminated.");
        submitExam();
    }
}

function showProctoringMessage(message) {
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

navigator.mediaDevices.getUserMedia({ video: true, audio: true })
    .then(stream => {
        const video = document.getElementById('webcam');
        if (video) video.srcObject = stream;

        const audioContext = new AudioContext();
        const analyser = audioContext.createAnalyser();
        const microphone = audioContext.createMediaStreamSource(stream);
        microphone.connect(analyser);
        analyser.fftSize = 2048;
        const bufferLength = analyser.frequencyBinCount;
        const dataArray = new Uint8Array(bufferLength);

        setInterval(() => {
            analyser.getByteFrequencyData(dataArray);
            const volume = dataArray.reduce((a, b) => a + b) / bufferLength;
            if (volume > VOLUME_THRESHOLD) {
                audioViolationCount++;
                if (audioViolationCount >= VIOLATION_LIMIT) {
                    logViolation('audio_anomaly');
                    incrementGlobalViolationCount('audio_anomaly');
                    audioViolationCount = 0;
                }
            }
        }, 1000);

        async function loadFaceDetection() {
            await faceapi.nets.tinyFaceDetector.loadFromUri('/exam_portal1/assets/face-api-models');
            await faceapi.nets.faceLandmark68Net.loadFromUri('/exam_portal1/assets/face-api-models');
            setInterval(async () => {
                const faces = await faceapi.detectAllFaces(video, new faceapi.TinyFaceDetectorOptions());
                if (faces.length > 1) {
                    videoViolationCount++;
                    if (videoViolationCount >= VIOLATION_LIMIT) {
                        logViolation('multiple_faces');
                        incrementGlobalViolationCount('multiple_faces');
                        videoViolationCount = 0;
                    }
                } else if (faces.length === 0) {
                    videoViolationCount++;
                    if (videoViolationCount >= VIOLATION_LIMIT) {
                        logViolation('no_face');
                        incrementGlobalViolationCount('no_face');
                        videoViolationCount = 0;
                    }
                }
            }, 2000);
        }
        loadFaceDetection();
    })
    .catch(err => {
        alert('Webcam/microphone access denied: ' + err.message);
        logViolation('webcam_access_denied');
    });