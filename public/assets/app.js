const csrfMeta = document.querySelector('meta[name="csrf-token"]');

async function apiRequest(payload) {
    const response = await fetch('api.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfMeta ? csrfMeta.content : ''
        },
        body: JSON.stringify(payload)
    });

    const text = await response.text();
    let data;

    try {
        data = JSON.parse(text);
    } catch {
        throw new Error('El servidor devolvió una respuesta no válida. Inténtalo de nuevo en unos segundos.');
    }

    if (!response.ok || !data.ok) {
        const error = new Error(data.warning || 'No fue posible completar la solicitud.');
        error.data = data;
        throw error;
    }

    return data;
}

function showAlert(element, message, type = 'danger') {
    element.className = `alert ${type}`;
    element.textContent = message;
}

function setFormBusy(form, busy) {
    const button = form.querySelector('button[type="submit"]');
    if (button) button.disabled = busy;
}

const scanForm = document.getElementById('scanForm');
if (scanForm) {
    const type = document.getElementById('scanType');
    const content = document.getElementById('scanContent');
    const alertBox = document.getElementById('scanAlert');
    const resultBox = document.getElementById('scanResult');
    const loading = document.getElementById('scanLoading');

    type.addEventListener('change', () => {
        content.placeholder = type.value === 'url'
            ? 'https://ejemplo.com/ruta'
            : 'Pega aquí el mensaje que deseas revisar...';
        content.maxLength = type.value === 'url' ? 2048 : 5000;
    });

    scanForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        alertBox.className = 'alert hidden';
        resultBox.className = 'result-card hidden';
        loading.classList.remove('hidden');
        setFormBusy(scanForm, true);

        try {
            const data = await apiRequest({
                action: 'analyze',
                type: type.value,
                content: content.value.trim()
            });

            const list = data.indicators.length
                ? `<ul>${data.indicators.map(item => `<li>${escapeHtml(item)}</li>`).join('')}</ul>`
                : '<p>No se detectaron indicadores fuertes con las reglas actuales.</p>';

            resultBox.innerHTML = `
                <div class="result-top">
                    <div><span class="eyebrow">Resultado</span><h3>${escapeHtml(riskLabel(data.risk))}</h3></div>
                    <div class="score">${data.score}<small>/100</small></div>
                </div>
                ${data.domain ? `<p><strong>Dominio:</strong> ${escapeHtml(data.domain)}</p>` : ''}
                <h4>Señales detectadas</h4>${list}
                <div class="recommendation"><strong>Recomendación</strong><p>${escapeHtml(data.recommendation)}</p></div>
                <p class="result-id">ID del análisis: ${escapeHtml(data.id)}</p>`;
            resultBox.classList.remove('hidden');
        } catch (error) {
            showAlert(alertBox, error.message);
            if (error.data?.requires_auth) {
                alertBox.innerHTML += ' <a href="register.php">Crear cuenta</a> o <a href="login.php">iniciar sesión</a>.';
            }
        } finally {
            loading.classList.add('hidden');
            setFormBusy(scanForm, false);
        }
    });
}

const reportForm = document.getElementById('reportForm');
if (reportForm) {
    reportForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const alertBox = document.getElementById('reportAlert');
        const form = new FormData(reportForm);
        setFormBusy(reportForm, true);

        try {
            const data = await apiRequest({
                action: 'report',
                analysis_id: form.get('analysis_id') || '',
                message: form.get('message') || ''
            });
            showAlert(alertBox, data.message, 'success');
            reportForm.reset();
            // Recarga para que el reporte aparezca en «Mis reportes».
            setTimeout(() => window.location.reload(), 900);
        } catch (error) {
            showAlert(alertBox, error.message);
        } finally {
            setFormBusy(reportForm, false);
        }
    });
}

const surveyForm = document.getElementById('surveyForm');
if (surveyForm) {
    surveyForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const alertBox = document.getElementById('surveyAlert');
        const form = new FormData(surveyForm);
        setFormBusy(surveyForm, true);

        try {
            const data = await apiRequest({
                action: 'satisfaction',
                analysis_id: form.get('analysis_id') || '',
                rating: Number(form.get('rating')),
                comment: form.get('comment') || ''
            });
            showAlert(alertBox, data.message, 'success');
            surveyForm.reset();
        } catch (error) {
            showAlert(alertBox, error.message);
        } finally {
            setFormBusy(surveyForm, false);
        }
    });
}

function riskLabel(risk) {
    const labels = { bajo: 'Riesgo bajo', medio: 'Riesgo medio', alto: 'Riesgo alto', critico: 'Riesgo crítico' };
    return labels[risk] || risk;
}

function escapeHtml(value) {
    return String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
