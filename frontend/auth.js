// auth.js — agrega el token de sesión a los pedidos al backend
(function () {
  var API_HOSTS = ['svr2.pumpkinseed-broadnose.ts.net:8443'];
  var LOGINS = {
    '/login': 'estudiante',
    '/docente/login': 'docente',
    '/secretaria/login': 'secretaria',
    '/tic/login': 'tic',
    '/directivos/login': 'directivos'
  };
  var PAGINA_ROL = {
    secretaria: 'secretaria', tic: 'tic', directivos: 'directivos',
    docente: 'docente', panel: 'estudiante', acceso: 'estudiante',
    inscripcion: 'estudiante', 'constancia.html': 'estudiante'
  };

  function esApi(u) {
    return API_HOSTS.indexOf(u.host) !== -1 ||
           (u.hostname === location.hostname && u.port === '8080') ||
           // API nueva (Yii2), servida por el mismo nginx del sitio
           (u.origin === location.origin && u.pathname.indexOf('/api/v2/') === 0);
  }
  function rolDePagina() {
    return PAGINA_ROL[location.pathname.split('/')[1] || ''] || null;
  }

  window.ifdcToken = function (rol) {
    try { return localStorage.getItem('ifdc_token_' + rol); } catch (e) { return null; }
  };

  var fetchOriginal = window.fetch.bind(window);
  window.fetch = function (input, init) {
    var url;
    try { url = new URL(typeof input === 'string' ? input : input.url, location.href); }
    catch (e) { return fetchOriginal(input, init); }
    if (!esApi(url)) return fetchOriginal(input, init);

    init = init || {};
    var rol = rolDePagina();
    var token = rol ? window.ifdcToken(rol) : null;
    if (token) {
      var headers = new Headers(init.headers || (input instanceof Request ? input.headers : undefined));
      headers.set('Authorization', 'Bearer ' + token);
      init.headers = headers;
    }

    var p = fetchOriginal(input, init);
    var rolLogin = LOGINS[url.pathname];
    if (!rolLogin) return p;

    // Si es un login, guardar el token antes de devolver la respuesta a la página
    return p.then(function (res) {
      return res.clone().json().then(function (d) {
        if (d && d.ok && d.token) {
          try { localStorage.setItem('ifdc_token_' + rolLogin, d.token); } catch (e) {}
        }
      }).catch(function () {}).then(function () { return res; });
    });
  };
})();

// Sesiones viejas (de antes del token): forzar un nuevo login
(function () {
  try {
    var seg = location.pathname.split('/')[1] || '';
    if ((seg === 'panel' || seg === 'constancia.html') &&
        localStorage.getItem('estudiante_dni') &&
        !localStorage.getItem('ifdc_token_estudiante')) {
      localStorage.removeItem('estudiante_dni');
      location.replace('/acceso/');
    }
    if (seg === 'docente' &&
        localStorage.getItem('docente_auth') &&
        !localStorage.getItem('ifdc_token_docente')) {
      localStorage.removeItem('docente_auth');
      localStorage.removeItem('docente_data');
      location.replace('/docente/');
    }
  } catch (e) {}
})();
