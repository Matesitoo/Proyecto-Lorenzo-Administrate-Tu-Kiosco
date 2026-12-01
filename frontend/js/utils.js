// utils.js - Funciones utilitarias compartidas

// Toast notifications
function mostrarToast(mensaje, tipo = 'success') {
    const toast = document.createElement('div');
    toast.className = `toast toast-${tipo}`;
    toast.textContent = mensaje;
    document.body.appendChild(toast);
    
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(100%)';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

function escaparHTML(valor) {
    return String(valor == null ? '' : valor).replace(/[&<>"']/g, function(caracter) {
        switch (caracter) {
            case '&': return '&amp;';
            case '<': return '&lt;';
            case '>': return '&gt;';
            case '"': return '&quot;';
            case "'": return '&#39;';
            default: return caracter;
        }
    });
}

// Validar que los campos sean números positivos
function validarNumeroPositivo(valor, campo) {
    const num = parseFloat(valor);
    if (isNaN(num) || num < 0) {
        mostrarToast(campo + ' debe ser un numero positivo', 'error');
        return false;
    }
    return true;
}

// Formatear moneda
function formatearMoneda(valor) {
    return new Intl.NumberFormat('es-AR', {
        style: 'currency',
        currency: 'ARS',
        minimumFractionDigits: 2
    }).format(valor);
}

// Convertir fechas MySQL al formato visible usado por las vistas
function formatearFechaVista(fecha) {
    if (!fecha) return '';
    var partes = fecha.trim().split(/[\sT]/);
    var diaMesAnio = partes[0].split('-');
    if (diaMesAnio.length !== 3) return fecha;

    var fechaBase = diaMesAnio[2] + '/' + diaMesAnio[1] + '/' + diaMesAnio[0];
    if (!partes[1]) return fechaBase;

    var hora = partes[1].split('.')[0];
    return fechaBase + ', ' + hora;
}

// Generar ID unico
function generarId() {
    return Date.now().toString(36) + Math.random().toString(36).substr(2, 5);
}

// Obtener usuario actual
function getUsuarioActual() {
    return JSON.parse(localStorage.getItem('usuarioActual') || 'null');
}

// Verificar si es admin
function esAdmin() {
    const usuario = getUsuarioActual();
    return usuario && usuario.rol === 'admin';
}

// Cerrar sesion
async function cerrarSesion() {
    try {
        await api('logout');
    } catch (error) {
        mostrarToast(error.message || 'No se pudo cerrar la sesión', 'error');
        return;
    }
    localStorage.removeItem('usuarioActual');
    window.location.href = 'login.html';
}

// Exigir una sesion real del servidor
async function comprobarSesion() {
    try {
        var result = await api('session');
        if (!result.usuario) {
            window.location.href = 'login.html';
            return null;
        }
        localStorage.setItem('usuarioActual', JSON.stringify(result.usuario));
        return result.usuario;
    } catch (error) {
        window.location.href = 'login.html';
        return null;
    }
}