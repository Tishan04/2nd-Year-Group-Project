const descInput = document.getElementById('descInput');
const charCount = document.getElementById('charCount');
descInput.addEventListener('input', () => {
    charCount.textContent = descInput.value.length;
});


document.getElementById('btnGetLocation').addEventListener('click', function() {
    const status = document.getElementById('locationStatus');
    if (!navigator.geolocation) {
        status.textContent = "Geolocation is not supported by your browser.";
        return;
    }
    status.textContent = "Fetching GPS coordinates...";
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            document.getElementById('latitude').value = pos.coords.latitude.toFixed(6);
            document.getElementById('longitude').value = pos.coords.longitude.toFixed(6);
            status.innerHTML = `<i class="fa-solid fa-check text-green"></i> Coordinates captured (${pos.coords.latitude.toFixed(4)}, ${pos.coords.longitude.toFixed(4)})`;
        },
        () => {
            status.textContent = "Unable to retrieve location. Please allow location access.";
        }
    );
});


const dropzone = document.getElementById('dropzone');
const fileInput = document.getElementById('evidenceInput');
const fileList = document.getElementById('fileList');

dropzone.addEventListener('click', () => fileInput.click());
dropzone.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('dragover'); });
dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
dropzone.addEventListener('drop', (e) => {
    e.preventDefault();
    dropzone.classList.remove('dragover');
    fileInput.files = e.dataTransfer.files;
    renderFiles();
});
fileInput.addEventListener('change', renderFiles);

function renderFiles() {
    fileList.innerHTML = '';
    Array.from(fileInput.files).forEach(file => {
        const div = document.createElement('div');
        div.className = 'file-item';
        div.textContent = `${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;
        fileList.appendChild(div);
    });
}