<?php
// =========================
// Conexión a la Base de Datos
// =========================
$conexion = new mysqli("localhost", "root", "", "guardianesdelaciudad");
if ($conexion->connect_error) {
    die("Error en la conexión: " . $conexion->connect_error);
}

// =========================
// Manejo de Login y Registro
// =========================
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST["accion"]) && $_POST["accion"] == "registrar") {
        $usuario = $_POST["usuario"];
        $email = $_POST["email"];
        $password = $_POST["password"];

        // Verificar si el usuario o email ya existen
        $check_sql = "SELECT * FROM usuarios WHERE username='$usuario' OR email='$email'";
        $check_result = $conexion->query($check_sql);
        
        if ($check_result->num_rows > 0) {
            echo "existe";
        } else {
            // Hash de la contraseña por seguridad
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $sql = "INSERT INTO usuarios (username, email, password, created_at) VALUES ('$usuario', '$email', '$hashed_password', NOW())";
            if ($conexion->query($sql)) {
                echo "ok";
            } else {
                echo "error";
            }
        }
        exit;
    }

    if (isset($_POST["accion"]) && $_POST["accion"] == "login") {
        $usuario = $_POST["usuario"];
        $password = $_POST["password"];

        // Buscar por username o email
        $sql = "SELECT * FROM usuarios WHERE username='$usuario' OR email='$usuario'";
        $result = $conexion->query($sql);

        if ($result->num_rows > 0) {
            $user_data = $result->fetch_assoc();
            // Verificar la contraseña hasheada
            if (password_verify($password, $user_data['password'])) {
                echo "ok";
            } else {
                echo "error";
            }
        } else {
            echo "error";
        }
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guardianes de la Ciudad</title>
    <link rel="icon" href="imagenes/auto.jpg" type="image/x-icon">
    <style>
        /* ============= TU ESTILO ORIGINAL ============= */
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Arial',sans-serif;background:linear-gradient(135deg,#20d67bff 0%,#16d164ff 100%);min-height:100vh;display:flex;justify-content:center;align-items:center;overflow:hidden}
        .container{width:90%;max-width:800px;background:rgba(255,255,255,0.95);border-radius:20px;box-shadow:0 20px 40px rgba(0,0,0,0.3);overflow:hidden;backdrop-filter:blur(10px)}
        .header{background:linear-gradient(45deg,#1e3c72,#2a5298);color:white;padding:20px;text-align:center}
        .content{padding:40px;min-height:400px}
        .loading-screen{text-align:center}
        .game-logo{font-size:2.5em;color:#1e3c72;margin-bottom:30px;font-weight:bold}
        .progress-container{width:100%;height:20px;background:#e0e0e0;border-radius:10px;overflow:hidden;margin:20px 0}
        .progress-bar{height:100%;background:linear-gradient(45deg,#4CAF50,#45a049);width:0%;transition:width 0.3s ease;position:relative}
        .progress-bar::after{content:'';position:absolute;top:0;left:0;bottom:0;right:0;background:linear-gradient(90deg,transparent,rgba(255,255,255,0.4),transparent);animation:shine 2s infinite}
        @keyframes shine{0%{transform:translateX(-100%)}100%{transform:translateX(100%)}}
        .progress-text{font-size:1.2em;color:#333;margin:10px 0}
        .loading-messages{font-style:italic;color:#666;min-height:20px}
        .login-screen,.register-screen{display:none}
        .form-group{margin-bottom:20px;text-align:left}
        .form-group label{display:block;margin-bottom:5px;color:#333;font-weight:bold}
        .form-group input{width:100%;padding:12px;border:2px solid #ddd;border-radius:8px;font-size:16px;transition:border-color 0.3s}
        .form-group input:focus{outline:none;border-color:#1e3c72}
        .btn{background:linear-gradient(45deg,#1e3c72,#2a5298);color:white;border:none;padding:12px 30px;border-radius:8px;cursor:pointer;font-size:16px;margin:10px 5px;transition:transform 0.2s,box-shadow 0.2s}
        .btn:hover{transform:translateY(-2px);box-shadow:0 5px 15px rgba(0,0,0,0.3)}
        .btn-secondary{background:linear-gradient(45deg,#666,#888)}
        .lobby-screen{display:none}
        .player-info{background:#f0f0f0;padding:15px;border-radius:10px;margin-bottom:20px}
        .players-list{background:#f8f8f8;border-radius:10px;padding:20px;margin:20px 0;max-height:200px;overflow-y:auto}
        .player-item{display:flex;justify-content:space-between;align-items:center;padding:10px;margin:5px 0;background:white;border-radius:5px;box-shadow:0 2px 5px rgba(0,0,0,0.1)}
        .player-status{padding:3px 8px;border-radius:12px;font-size:12px;font-weight:bold}
        .status-online{background:#4CAF50;color:white}
        .status-away{background:#FF9800;color:white}
        .status-busy{background:#f44336;color:white}
        .game-modes{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:15px;margin:20px 0}
        .game-mode{background:linear-gradient(135deg,#667eea,#764ba2);color:white;padding:20px;border-radius:10px;text-align:center;cursor:pointer;transition:transform 0.2s}
        .game-mode:hover{transform:scale(1.05)}
        .hidden{display:none!important}
        .fade-in{animation:fadeIn 0.5s ease-in}
        @keyframes fadeIn{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
        .chat-container{background:#f0f0f0;border-radius:10px;padding:15px;margin-top:20px}
        .chat-messages{height:150px;overflow-y:auto;background:white;border-radius:5px;padding:10px;margin-bottom:10px}
        .chat-input{display:flex;gap:10px}
        .chat-input input{flex:1;padding:8px;border:1px solid #ddd;border-radius:5px}
        .message{margin:5px 0;padding:5px;border-radius:3px}
        .message.system{background:#e3f2fd;color:#1976d2;font-style:italic}
        .message.user{background:#f0f0f0}
        .alert{padding:10px;margin:10px 0;border-radius:5px;text-align:center;font-weight:bold}
        .alert-success{background:#d4edda;color:#155724;border:1px solid #c3e6cb}
        .alert-error{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb}
        .alert-warning{background:#fff3cd;color:#856404;border:1px solid #ffeaa7}
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 id="header-title"> 🌍 Guardianes de la Ciudad</h1>
        </div>
        <div class="content">
            <!-- Pantalla de carga -->
            <div id="loading-screen" class="loading-screen">
                <div class="game-logo">🌟 GUARDIANES DE LA CIUDAD 🌟</div>
                <div class="progress-container"><div class="progress-bar" id="progress-bar"></div></div>
                <div class="progress-text" id="progress-text">Inicializando launcher... 0%</div>
                <div class="loading-messages" id="loading-messages">Preparando archivos del juego...</div>
            </div>

            <!-- Login -->
            <div id="login-screen" class="login-screen fade-in">
                <h2 style="text-align:center;margin-bottom:30px;color:#1e3c72;">Iniciar Sesión</h2>
                <div id="login-message"></div>
                <div class="form-group"><label for="username">Usuario o Email:</label><input type="text" id="username"></div>
                <div class="form-group"><label for="password">Contraseña:</label><input type="password" id="password"></div>
                <div style="text-align:center;">
                    <button class="btn" onclick="login()">Iniciar Sesión</button>
                    <button class="btn btn-secondary" onclick="showRegister()">Crear Cuenta</button>
                </div>
            </div>

            <!-- Registro -->
            <div id="register-screen" class="register-screen fade-in">
                <h2 style="text-align:center;margin-bottom:30px;color:#1e3c72;">Crear Cuenta</h2>
                <div id="register-message"></div>
                <div class="form-group"><label>Usuario:</label><input type="text" id="new-username"></div>
                <div class="form-group"><label>Email:</label><input type="email" id="new-email"></div>
                <div class="form-group"><label>Contraseña:</label><input type="password" id="new-password"></div>
                <div class="form-group"><label>Confirmar Contraseña:</label><input type="password" id="confirm-password"></div>
                <div style="text-align:center;">
                    <button class="btn" onclick="register()">Crear Cuenta</button>
                    <button class="btn btn-secondary" onclick="showLogin()">Volver al Login</button>
                </div>
            </div>

            <!-- Lobby -->
            <div id="lobby-screen" class="lobby-screen fade-in">
                <div class="player-info">
                    <h3>¡Bienvenido, <span id="player-name">Jugador</span>!</h3>
                    <p>Estado: <span class="status-online">En línea</span> | Nivel: 25 | Monedas: 1,250</p>
                </div>
                <h3>Modos de Juego:</h3>
                <div class="game-modes">
                    <div class="game-mode" onclick="joinGame('Battle Royale')"><h4>🏆 Battle Royale</h4><p>100 jugadores</p><small>Supervivencia extrema</small></div>
                    <div class="game-mode" onclick="joinGame('Team Deathmatch')"><h4>⚔️ Team Deathmatch</h4><p>8v8 jugadores</p><small>Combate en equipos</small></div>
                    <div class="game-mode" onclick="joinGame('Free For All')"><h4>💀 Free For All</h4><p>12 jugadores</p><small>Todos contra todos</small></div>
                </div>
                <h3>Jugadores en línea (<span id="player-count">247</span>):</h3>
                <div class="players-list" id="players-list"></div>
                <div class="chat-container">
                    <h4>Chat Global:</h4>
                    <div class="chat-messages" id="chat-messages"></div>
                    <div class="chat-input"><input type="text" id="chat-input" placeholder="Escribe un mensaje..." onkeypress="handleChatInput(event)"><button class="btn" onclick="sendMessage()">Enviar</button></div>
                </div>
            </div>
        </div>
    </div>

<script>
let currentUser=null,players=[],chatMessages=[];
const loadingMessages=["Preparando archivos del juego...","Verificando integridad de archivos...","Conectando con servidores...","Cargando assets gráficos...","Inicializando motor de juego...","Configurando multijugador...","Aplicando actualizaciones...","Cargando mapas...","Preparando sistema de audio...","Finalizando carga..."];
const playerNames=["ShadowHunter","FireStorm99","IceQueen","ThunderBolt","NightWolf","CyberNinja","DragonSlayer","PhoenixRising","StormBreaker","DarkKnight","LightningFast","IronFist","GhostRider","BlazeFury","FrostBite"];

window.onload=function(){startGameLoading();}

function startGameLoading(){let p=0,m=0;const i=setInterval(()=>{p+=Math.random()*15+5;if(p>=100){p=100;clearInterval(i);setTimeout(()=>{document.getElementById('loading-screen').style.display='none';document.getElementById('login-screen').style.display='block';document.getElementById('header-title').textContent='🔐 Iniciar Sesión';},1000)}document.getElementById('progress-bar').style.width=p+'%';document.getElementById('progress-text').textContent=`Cargando juego... ${Math.floor(p)}%`;if(m<loadingMessages.length-1&&p>(m+1)*10){m++;}document.getElementById('loading-messages').textContent=loadingMessages[m];},300+Math.random()*200);}

function showRegister(){document.getElementById('login-screen').style.display='none';document.getElementById('register-screen').style.display='block';document.getElementById('header-title').textContent='📝 Crear Cuenta';clearMessages();}
function showLogin(){document.getElementById('register-screen').style.display='none';document.getElementById('login-screen').style.display='block';document.getElementById('header-title').textContent='🔐 Iniciar Sesión';clearMessages();}

function clearMessages(){
    document.getElementById('login-message').innerHTML='';
    document.getElementById('register-message').innerHTML='';
}

function showMessage(elementId, message, type){
    const element = document.getElementById(elementId);
    element.innerHTML = `<div class="alert alert-${type}">${message}</div>`;
    setTimeout(()=>{element.innerHTML='';}, 5000);
}

function register(){
    const u=document.getElementById('new-username').value.trim(),
          e=document.getElementById('new-email').value.trim(),
          p=document.getElementById('new-password').value,
          c=document.getElementById('confirm-password').value;
    
    if(!u||!e||!p||!c){
        showMessage('register-message', 'Por favor completa todos los campos', 'error');
        return;
    }
    
    if(u.length < 3){
        showMessage('register-message', 'El usuario debe tener al menos 3 caracteres', 'error');
        return;
    }
    
    if(p.length < 6){
        showMessage('register-message', 'La contraseña debe tener al menos 6 caracteres', 'error');
        return;
    }
    
    if(p!==c){
        showMessage('register-message', 'Las contraseñas no coinciden', 'error');
        return;
    }

    // Validar formato de email
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if(!emailRegex.test(e)){
        showMessage('register-message', 'Por favor ingresa un email válido', 'error');
        return;
    }

    fetch("",{
        method:"POST",
        body:new URLSearchParams({accion:"registrar",usuario:u,email:e,password:p})
    }).then(r=>r.text()).then(res=>{
        if(res==="ok"){
            showMessage('register-message', '¡Cuenta creada exitosamente! Puedes iniciar sesión ahora.', 'success');
            setTimeout(()=>{showLogin();}, 2000);
        } else if(res==="existe"){
            showMessage('register-message', 'El usuario o email ya está registrado', 'warning');
        } else {
            showMessage('register-message', 'Error al crear la cuenta. Intenta de nuevo.', 'error');
        }
    }).catch(err=>{
        showMessage('register-message', 'Error de conexión. Verifica tu conexión a internet.', 'error');
    });
}

function login(){
    const u=document.getElementById('username').value.trim(),
          p=document.getElementById('password').value;
    
    if(!u||!p){
        showMessage('login-message', 'Por favor completa todos los campos', 'error');
        return;
    }

    fetch("",{
        method:"POST",
        body:new URLSearchParams({accion:"login",usuario:u,password:p})
    }).then(r=>r.text()).then(res=>{
        if(res==="ok"){
            currentUser=u;
            document.getElementById('player-name').textContent=u;
            document.getElementById('login-screen').style.display='none';
            document.getElementById('lobby-screen').style.display='block';
            document.getElementById('header-title').textContent='🏠 Lobby Principal';
            initializeLobby();
        } else {
            showMessage('login-message', 'Usuario o contraseña incorrectos', 'error');
        }
    }).catch(err=>{
        showMessage('login-message', 'Error de conexión. Verifica tu conexión a internet.', 'error');
    });
}

function initializeLobby(){generateRandomPlayers();updatePlayersList();startChatSimulation();addChatMessage('Sistema','¡Bienvenido al lobby! Selecciona un modo de juego para comenzar.','system');}
function generateRandomPlayers(){players=[];const n=12+Math.floor(Math.random()*8);for(let i=0;i<n;i++){const s=['online','away','busy'];players.push({name:playerNames[Math.floor(Math.random()*playerNames.length)]+Math.floor(Math.random()*1000),level:1+Math.floor(Math.random()*50),status:s[Math.floor(Math.random()*s.length)]});}}
function updatePlayersList(){const l=document.getElementById('players-list');l.innerHTML='';players.forEach(p=>{const d=document.createElement('div');d.className='player-item';d.innerHTML=`<span><strong>${p.name}</strong> (Nivel ${p.level})</span><span class="player-status status-${p.status}">${getStatusText(p.status)}</span>`;l.appendChild(d);});document.getElementById('player-count').textContent=players.length+235;}
function getStatusText(s){return{'online':'En línea','away':'Ausente','busy':'Ocupado'}[s];}
function joinGame(m){alert(`🎮 Buscando partida en ${m}...\n\n⏳ Conectando con otros jugadores...\n🔄 Cargando mapa...\n\n¡Partida encontrada!`);}
function startChatSimulation(){const ms=["Alguien quiere hacer equipo?","GG en la última partida!","Nuevo récord personal 💪","¿Cuál es el mejor modo de juego?","¡Acabamos de ganar una partida épica!","¿Alguien tiene tips para principiantes?","El nuevo mapa está increíble","Formando escuadrón, únanse!"];setInterval(()=>{if(Math.random()>0.7){const rp=players[Math.floor(Math.random()*players.length)];const rm=ms[Math.floor(Math.random()*ms.length)];addChatMessage(rp.name,rm,'user');}},3000);}
function addChatMessage(s,m,t){const c=document.getElementById('chat-messages');const d=document.createElement('div');d.className=`message ${t}`;d.innerHTML=`<strong>${s}:</strong> ${m}`;c.appendChild(d);c.scrollTop=c.scrollHeight;if(c.children.length>50){c.removeChild(c.firstChild);}}
function sendMessage(){const i=document.getElementById('chat-input');const m=i.value.trim();if(m){addChatMessage(currentUser,m,'user');i.value='';}}
function handleChatInput(e){if(e.key==='Enter'){sendMessage();}}
setInterval(()=>{if(Math.random()>0.8){const rp=players[Math.floor(Math.random()*players.length)];const s=['online','away','busy'];rp.status=s[Math.floor(Math.random()*s.length)];updatePlayersList();}},5000);
</script>
</body>
</html>
