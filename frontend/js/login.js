// login.js - Sistema de autenticacion

console.log('login.js cargado correctamente');

async function validarLogin(event) {
    event.preventDefault();

    var usuarioInput = document.getElementById('usuario');
    var contraseniaInput = document.getElementById('contrasenia');
    var mensajeError = document.getElementById('mensajeError');

    var usuarioIngresado = usuarioInput.value.trim();
    var contraseniaIngresada = contraseniaInput.value;

    if (!usuarioIngresado || !contraseniaIngresada) {
        mensajeError.innerText = 'Complete todos los campos.';
        mensajeError.style.display = 'block';
        return;
    }

    try {
        var result = await api('login', {
            nombre_usuario: usuarioIngresado,
            contrasenia: contraseniaIngresada
        });
        localStorage.setItem('usuarioActual', JSON.stringify(result.usuario));
        window.location.href = 'index.html';
    } catch (error) {
        mensajeError.innerText = error.message;
        mensajeError.style.display = 'block';
    }
}

api('session').then(function(result) {
    if (result.usuario) {
        localStorage.setItem('usuarioActual', JSON.stringify(result.usuario));
        window.location.href = 'index.html';
    }
}).catch(function() {});