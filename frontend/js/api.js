// api.js - Cliente compartido para la API PHP

var API_URL = '../backend/api.php';

async function api(action, data) {
    data = data || {};
    data.action = action;

    var response = await fetch(API_URL, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        credentials: 'same-origin',
        body: JSON.stringify(data)
    });

    var result;
    try {
        result = await response.json();
    } catch (error) {
        throw new Error('La respuesta del servidor no es valida');
    }

    if (!response.ok || result.ok === false) {
        throw new Error(result.error || 'Error en la operacion');
    }
    return result;
}
