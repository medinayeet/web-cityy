<?php
// guardianes_with_maps.php
// Juego "Guardianes de la Ciudad" con Google Maps, misiones, comunidades y guardado seguro.
// EDITA las constantes abajo antes de usar:
define('DB_HOST','localhost');
define('DB_USER','root');    // <- cambia si tu usuario MySQL es distinto
define('DB_PASS','');        // <- cambia si tu usuario MySQL tiene contraseña
define('DB_NAME','guardianes'); // tu DB existente
define('GOOGLE_MAPS_API_KEY','TU_GOOGLE_MAPS_API_KEY'); // <- pega tu API Key aquí
// Si AUTO_APPROVE=true, las acciones reportadas se aprueban instantáneamente y afectan los puntajes.
define('AUTO_APPROVE', true);

// Conexión PDO
try {
    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (Exception $e) {
    echo "<h2>Error conectando a la base de datos:</h2><pre>".htmlspecialchars($e->getMessage())."</pre>";
    exit;
}

// Crear tablas básicas si no existen
$pdo->exec("CREATE TABLE IF NOT EXISTS communities (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  community_id INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (community_id) REFERENCES communities(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS missions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  description TEXT,
  power INT DEFAULT 10,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS progress (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  score INT DEFAULT 0,
  trees INT DEFAULT 0,
  garbage_collected INT DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS actions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  mission_id INT NOT NULL,
  lat DECIMAL(10,7) DEFAULT NULL,
  lng DECIMAL(10,7) DEFAULT NULL,
  photo VARCHAR(255) DEFAULT NULL,
  approved TINYINT DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (mission_id) REFERENCES missions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Insertar misiones iniciales si la tabla está vacía
$stmt = $pdo->query("SELECT COUNT(*) FROM missions");
if($stmt->fetchColumn() == 0){
    $ins = $pdo->prepare("INSERT INTO missions (title, description, power) VALUES (:t,:d,:p)");
    $missions_init = [
        ['Reciclar basura','Recoger y depositar basura en puntos de reciclaje',15],
        ['Plantar un árbol','Plantar un árbol en espacio público',30],
        ['Ahorrar agua','Reducir consumo de agua durante una semana',10],
        ['Caminar al trabajo','Ir caminando en lugar de usar vehículo',8],
        ['Ayudar al vecino','Ayudar a una persona mayor o necesitada',12]
    ];
    foreach($missions_init as $m) $ins->execute([':t'=>$m[0],':d'=>$m[1],':p'=>$m[2]]);
}

// ---------- AJAX endpoints ----------
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])){
    header('Content-Type: application/json; charset=utf-8');
    $act = $_POST['action'];

    // crear o recuperar usuario
    if($act === 'create_user'){
        $username = trim($_POST['username'] ?? '');
        if($username === '') { echo json_encode(['ok'=>false,'msg'=>'Nombre vacío']); exit; }
        $stmt = $pdo->prepare("INSERT IGNORE INTO users (username) VALUES (:u)");
        $stmt->execute([':u'=>$username]);
        $stmt = $pdo->prepare("SELECT id, username, community_id FROM users WHERE username = :u LIMIT 1");
        $stmt->execute([':u'=>$username]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if(!$u) { echo json_encode(['ok'=>false,'msg'=>'No se pudo crear/obtener usuario']); exit; }
        // asegurar fila progress
        $stmt = $pdo->prepare("SELECT id FROM progress WHERE user_id=:uid"); $stmt->execute([':uid'=>$u['id']]);
        if(!$stmt->fetch()){ $s2 = $pdo->prepare("INSERT INTO progress (user_id,score,trees,garbage_collected) VALUES (:uid,0,0,0)"); $s2->execute([':uid'=>$u['id']]); }
        echo json_encode(['ok'=>true,'user'=>$u]); exit;
    }

    // cargar progreso
    if($act === 'load_progress'){
        $username = trim($_POST['username'] ?? ''); if($username===''){ echo json_encode(['ok'=>false,'msg'=>'Nombre vacío']); exit; }
        $stmt = $pdo->prepare("SELECT u.id AS user_id, u.username, u.community_id, p.score, p.trees, p.garbage_collected FROM users u LEFT JOIN progress p ON p.user_id = u.id WHERE u.username = :u LIMIT 1");
        $stmt->execute([':u'=>$username]); $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if(!$r) { echo json_encode(['ok'=>false,'msg'=>'Usuario no existe']); exit; }
        if($r['score'] === null){ $pdo->prepare("INSERT INTO progress (user_id,score,trees,garbage_collected) VALUES (:uid,0,0,0)")->execute([':uid'=>$r['user_id']]); $r['score']=0;$r['trees']=0;$r['garbage_collected']=0; }
        echo json_encode(['ok'=>true,'progress'=>$r]); exit;
    }

    // guardar progreso (y opcionalmente cerrar sesion local cliente)
    if($act === 'save_progress'){
        $username = trim($_POST['username'] ?? ''); $score = intval($_POST['score'] ?? 0); $trees = intval($_POST['trees'] ?? 0); $garbage = intval($_POST['garbage'] ?? 0);
        if($username===''){ echo json_encode(['ok'=>false,'msg'=>'Nombre vacío']); exit; }
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :u LIMIT 1"); $stmt->execute([':u'=>$username]); $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if(!$u) { echo json_encode(['ok'=>false,'msg'=>'Usuario no encontrado']); exit; }
        $uid = $u['id'];
        $stmt = $pdo->prepare("UPDATE progress SET score=:s, trees=:t, garbage_collected=:g WHERE user_id=:uid");
        $stmt->execute([':s'=>$score,':t'=>$trees,':g'=>$garbage,':uid'=>$uid]);
        // retornar comunidad y leaderboard opcional
        echo json_encode(['ok'=>true,'msg'=>'Progreso guardado','reset_client'=>true]); exit;
    }

    // obtener leaderboard (usuarios y comunidades)
    if($act === 'get_leaderboard'){
        $rows = $pdo->query("SELECT u.username, COALESCE(p.score,0) AS score, COALESCE(p.trees,0) AS trees, COALESCE(p.garbage_collected,0) AS garbage FROM users u LEFT JOIN progress p ON p.user_id = u.id ORDER BY score DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        $coms = $pdo->query("SELECT c.id, c.name, COALESCE(SUM(p.score),0) AS score FROM communities c LEFT JOIN users u ON u.community_id=c.id LEFT JOIN progress p ON p.user_id=u.id GROUP BY c.id ORDER BY score DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok'=>true,'users'=>$rows,'communities'=>$coms]); exit;
    }

    // crear comunidad
    if($act === 'create_community'){
        $name = trim($_POST['name'] ?? ''); if($name===''){ echo json_encode(['ok'=>false,'msg'=>'Nombre requerido']); exit; }
        $stmt = $pdo->prepare("INSERT INTO communities (name) VALUES (:n)");
        try{ $stmt->execute([':n'=>$name]); $id = $pdo->lastInsertId(); echo json_encode(['ok'=>true,'community'=>['id'=>$id,'name'=>$name]]); } catch(Exception $e){ echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
        exit;
    }

    // unirse a comunidad
    if($act === 'join_community'){
        $username = trim($_POST['username'] ?? ''); $cid = intval($_POST['community_id'] ?? 0);
        if(!$username || !$cid){ echo json_encode(['ok'=>false,'msg'=>'datos faltan']); exit; }
        $stmt = $pdo->prepare("UPDATE users SET community_id=:c WHERE username=:u"); $stmt->execute([':c'=>$cid,':u'=>$username]); echo json_encode(['ok'=>true]); exit;
    }

    // registrar acción real (reportar) - opcional geolocalización
    if($act === 'register_action'){
        $username = trim($_POST['username'] ?? ''); $mission_id = intval($_POST['mission_id'] ?? 0);
        $lat = isset($_POST['lat']) && $_POST['lat']!=='' ? floatval($_POST['lat']) : null;
        $lng = isset($_POST['lng']) && $_POST['lng']!=='' ? floatval($_POST['lng']) : null;
        if(!$username || !$mission_id){ echo json_encode(['ok'=>false,'msg'=>'datos faltan']); exit; }
        // obtener user id
        $stmt = $pdo->prepare("SELECT id, community_id FROM users WHERE username=:u LIMIT 1"); $stmt->execute([':u'=>$username]); $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if(!$u) { echo json_encode(['ok'=>false,'msg'=>'Usuario no encontrado']); exit; }
        $uid = $u['id'];
        // insertar acción
        $approved = AUTO_APPROVE ? 1 : 0;
        $stmt = $pdo->prepare("INSERT INTO actions (user_id, mission_id, lat, lng, approved) VALUES (:u,:m,:lat,:lng,:ap)");
        $stmt->execute([':u'=>$uid,':m'=>$mission_id,':lat'=>$lat,':lng'=>$lng,':ap'=>$approved]);
        // si auto aprobado, sumar power al progreso
        if($approved){
            $stmt = $pdo->prepare("SELECT power FROM missions WHERE id=:id"); $stmt->execute([':id'=>$mission_id]); $power = intval($stmt->fetchColumn()); if(!$power) $power=10;
            // actualizar progress
            $stmt = $pdo->prepare("UPDATE progress SET score = score + :p WHERE user_id = :u"); $stmt->execute([':p'=>$power,':u'=>$uid]);
            // obtener nuevo progress
            $stmt = $pdo->prepare("SELECT score, trees, garbage_collected FROM progress WHERE user_id = :u"); $stmt->execute([':u'=>$uid]); $row = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode(['ok'=>true,'approved'=>true,'power'=>$power,'progress'=>$row]); exit;
        } else {
            echo json_encode(['ok'=>true,'approved'=>false,'msg'=>'Acción enviada para revisión']); exit;
        }
    }

    // obtener acciones aprobadas para map
    if($act === 'get_actions'){
        $stmt = $pdo->prepare("SELECT a.*, m.title, u.username FROM actions a LEFT JOIN missions m ON m.id=a.mission_id LEFT JOIN users u ON u.id=a.user_id WHERE a.approved=1 AND a.lat IS NOT NULL AND a.lng IS NOT NULL ORDER BY a.created_at DESC LIMIT 100");
        $stmt->execute(); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC); echo json_encode(['ok'=>true,'actions'=>$rows]); exit;
    }

    echo json_encode(['ok'=>false,'msg'=>'Accion desconocida']); exit;
}
// ---------- end AJAX ----------

// Si llegamos hasta aquí, imprimimos la UI + juego + mapa
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>Guardianes — Chongoyape (Maps + Multiplayer-safe)</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{font-family:Inter, system-ui, Arial, sans-serif;background:#eef9ef;margin:12px}
  .layout{display:flex;gap:12px}
  .left{flex:1}
  canvas{background:linear-gradient(#9be6a0,#7fcf74);border-radius:10px;display:block;width:100%;height:auto}
  .panel{width:360px;background:#fff;padding:12px;border-radius:10px;box-shadow:0 6px 18px rgba(0,0,0,0.06)}
  label{font-weight:600}
  .small{font-size:13px;color:#444}
  #map{height:280px;width:100%;border-radius:8px;margin-top:8px}
  .muted{color:#666}
</style>
</head>
<body>
<div class="d-flex justify-content-between align-items-center mb-2">
  <div>
    <h3>Guardianes de la Ciudad — Chongoyape</h3>
    <div class="small">Aventura + simulación. Reporta acciones reales y transforma tu ciudad virtual.</div>
  </div>
  <div class="text-end muted">Map: Chongoyape • Colabora con tu barrio</div>
</div>

<div class="layout">
  <div class="left">
    <canvas id="gameCanvas" width="980" height="560"></canvas>
    <div class="mt-2">
      <button id="btn_report_action" class="btn btn-outline-primary">Reportar acción real (GPS)</button>
      <button id="btn_save_logout" class="btn btn-success">Guardar y Cerrar sesión</button>
      <span id="current_user" class="ms-3 muted">No hay jugador</span>
    </div>
  </div>

  <div class="panel">
    <div class="mb-2">
      <label>Nombre del jugador</label>
      <input id="username" class="form-control" placeholder="Ej: Pepe" />
    </div>
    <div class="d-flex gap-2 mb-2">
      <button id="btn_start" class="btn btn-primary">Entrar / Cargar</button>
      <button id="btn_save" class="btn btn-secondary" disabled>Guardar progreso</button>
    </div>

    <div class="mb-2">
      <label>Misión a reportar</label>
      <select id="mission_select" class="form-select"></select>
    </div>

    <div class="mb-2 small">
      <div>Puntos: <b id="ui_score">0</b></div>
      <div>Basura recogida: <b id="ui_garbage">0</b></div>
      <div>Árboles plantados: <b id="ui_trees">0</b></div>
    </div>

    <div id="map"></div>

    <div class="mt-2">
      <label>Comunidades</label>
      <div class="input-group mb-2">
        <input id="new_community_name" class="form-control" placeholder="Nombre comunidad" />
        <button id="btn_create_community" class="btn btn-outline-success">Crear</button>
      </div>
      <div class="input-group mb-2">
        <select id="community_list" class="form-select"></select>
        <button id="btn_join_community" class="btn btn-outline-primary">Unirse</button>
      </div>
    </div>

    <div class="mt-2">
      <label>Leaderboard (Usuarios)</label>
      <div id="leaderboard_users" style="max-height:140px;overflow:auto;border-top:1px solid #efefef;padding-top:6px"></div>
      <label class="mt-2">Leaderboard (Comunidades)</label>
      <div id="leaderboard_coms" style="max-height:120px;overflow:auto;border-top:1px solid #efefef;padding-top:6px"></div>
    </div>

    <div class="mt-2 muted small">Nota: las acciones reportadas pueden ser aprobadas automáticamente (configurable).</div>
  </div>
</div>

<script>
const GMAP_KEY = '<?php echo addslashes(GOOGLE_MAPS_API_KEY); ?>';
const CHONGOYAPE = { lat: -6.64056, lng: -79.38917 };
let map, markers = [];

async function postAction(data){
  const fd = new FormData();
  for(const k in data) fd.append(k, data[k]);
  const res = await fetch('', { method:'POST', body: fd });
  return res.json();
}

// inicializar misiones y UI
async function loadMissions(){
  const r = await postAction({ action: 'get_leaderboard' }); // this also returns missions? no – we'll fetch missions via a small route
  // We'll fetch missions by making a direct request to server endpoint returning missions via SQL query inside PHP earlier? We don't have endpoint; instead we'll request via a tiny AJAX that reuses POST action 'list_missions' - but it's not defined server-side. Instead embed missions from server side using inline PHP here.
}
</script>

<script>
// Insert missions dropdown from server-side rendered list
<?php
$missions = $pdo->query("SELECT id, title, power FROM missions ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
echo "const MISSIONS = ".json_encode($missions).";\n";
// communities list
$coms = $pdo->query("SELECT id, name FROM communities ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
echo "const COMMUNITIES_INIT = ".json_encode($coms).";\n";
?>
</script>

<script>
// Client-side game logic (based on earlier prototype), plus map integration and endpoints usage
const canvas = document.getElementById('gameCanvas'); const ctx = canvas.getContext('2d');
let W = canvas.width, H = canvas.height;
let user = null; // username
let user_id = null;
let inGame = false;
let score = 0, garbageCollected = 0, treesPlanted = 0;
let garbageItems = [], trees = [];
let spawnTimer = 0; let keys = {};

// simple sprites using colored boxes / emoji to keep lightweight
function spawnGarbage(){ const m=60; const x = Math.random()*(W-2*m)+m; const y = Math.random()*(H-2*m)+m; garbageItems.push({x,y,w:28,h:28}); }
function plantTreeAt(x,y){ trees.push({x,y}); treesPlanted++; score += 25; updateUI(); }
function rectIntersect(a,b){ return !(a.x + a.w < b.x || a.x > b.x + b.w || a.y + a.h < b.y || a.y > b.y + b.h); }

// load missions into select
function populateMissions(){ const sel = document.getElementById('mission_select'); sel.innerHTML = ''; MISSIONS.forEach(m => { const o = document.createElement('option'); o.value = m.id; o.textContent = `${m.title} (+${m.power} pts)`; sel.appendChild(o); }); }
function populateCommunities(){ const sel = document.getElementById('community_list'); sel.innerHTML = '<option value="">(Selecciona)</option>'; COMMUNITIES_INIT.forEach(c=>{ const o=document.createElement('option'); o.value=c.id; o.textContent=c.name; sel.appendChild(o); }); }

function updateUI(){ document.getElementById('ui_score').innerText = score; document.getElementById('ui_garbage').innerText = garbageCollected; document.getElementById('ui_trees').innerText = treesPlanted; document.getElementById('current_user').innerText = user ? ('Jugador: '+user) : 'No hay jugador'; }

// game loop & draw
let player = { x:100, y:260, w:36, h:56, speed:3, frame:0, anim:0 };
window.addEventListener('keydown', e=>{ keys[e.key.toLowerCase()]=true; if(e.key===' ') { // plant
  plantTreeAt(player.x + player.w/2, player.y + player.h/2);
  e.preventDefault(); }
});
window.addEventListener('keyup', e=>{ keys[e.key.toLowerCase()]=false; });

function gameUpdate(){ if(!inGame) return; if(keys['arrowleft']||keys['a']) player.x -= player.speed; if(keys['arrowright']||keys['d']) player.x += player.speed; if(keys['arrowup']||keys['w']) player.y -= player.speed; if(keys['arrowdown']||keys['s']) player.y += player.speed; player.x = Math.max(8, Math.min(player.x, W - player.w - 8)); player.y = Math.max(8, Math.min(player.y, H - player.h - 8));
 garbageItems.forEach(g=>{ if(!g.collected && rectIntersect(player, g)){ g.collected = true; score += 10; garbageCollected++; updateUI(); }});
 garbageItems = garbageItems.filter(g=>!g.collected);
 spawnTimer++; if(spawnTimer>80){ spawnTimer=0; if(garbageItems.length<10) spawnGarbage(); }
}

function drawGame(){ ctx.clearRect(0,0,W,H); ctx.fillStyle='#dff7d8'; ctx.fillRect(0,0,W,H);
 // sidewalks
 ctx.fillStyle='#efe9e1'; for(let i=0;i<W;i+=120) ctx.fillRect(i,60,60,18);
 // trees
 trees.forEach(t=>{ ctx.fillStyle='#7a4b2b'; ctx.fillRect(t.x-4,t.y,8,18); ctx.beginPath(); ctx.fillStyle='#228b22'; ctx.arc(t.x,t.y-8,16,0,Math.PI*2); ctx.fill();});
 // garbage
 garbageItems.forEach(g=>{ ctx.fillStyle='#555'; ctx.fillRect(g.x,g.y,g.w,g.h); ctx.fillStyle='white'; ctx.font='14px sans-serif'; ctx.fillText('🗑️', g.x+2, g.y+16); });
 // player
 ctx.fillStyle='#ffdd66'; ctx.fillRect(player.x, player.y, player.w, player.h); ctx.fillStyle='#000'; ctx.fillText('🙂', player.x+6, player.y+32);
 // overlay
 ctx.fillStyle='rgba(255,255,255,0.9)'; ctx.fillRect(8,8,260,64);
 ctx.fillStyle='#111'; ctx.font='14px sans-serif'; ctx.fillText('Jugador: '+(user||'—'), 16,28); ctx.fillText('Puntos: '+score, 16,48);
}

function loop(){ gameUpdate(); drawGame(); requestAnimationFrame(loop); }

// start minimal
for(let i=0;i<6;i++) spawnGarbage(); loop(); populateMissions(); populateCommunities(); updateUI();

// Map integration
function initMap(){ map = new google.maps.Map(document.getElementById('map'), { center: CHONGOYAPE, zoom: 14 }); loadActionsToMap(); }

let mapMarkers = [];
async function loadActionsToMap(){ // fetch actions
  try{
    const res = await postAction({ action: 'get_actions' });
    if(!res.ok) return;
    // clear markers
    mapMarkers.forEach(m => m.setMap(null)); mapMarkers = [];
    res.actions.forEach(a => {
      const pos = { lat: parseFloat(a.lat), lng: parseFloat(a.lng) };
      const mk = new google.maps.Marker({ position: pos, map, title: a.title + ' — ' + a.username });
      const info = new google.maps.InfoWindow({ content: `<b>${a.title}</b><br/>${a.username}<br/>${a.created_at}` });
      mk.addListener('click', ()=>info.open(map, mk)); mapMarkers.push(mk);
    });
  }catch(e){ console.error(e); }
}

// periodic refresh
setInterval(()=>{ loadActionsToMap(); refreshLeaderboards(); }, 15000);

// UI actions: start, save, logout, report, community create/join
document.getElementById('btn_start').addEventListener('click', async ()=>{
  const uname = document.getElementById('username').value.trim(); if(!uname) return alert('Escribe tu nombre');
  const r = await postAction({ action: 'create_user', username: uname }); if(!r.ok) return alert(r.msg || 'Error');
  user = r.user.username; user_id = r.user.id || null; // id may not be returned earlier; server returns id in user when created
  // load progress
  const r2 = await postAction({ action: 'load_progress', username: user }); if(!r2.ok) return alert(r2.msg || 'Error cargando');
  score = parseInt(r2.progress.score); treesPlanted = parseInt(r2.progress.trees); garbageCollected = parseInt(r2.progress.garbage_collected);
  updateUI(); document.getElementById('btn_save').disabled = false; document.getElementById('username').disabled = true; inGame = true; // let them play
});

document.getElementById('btn_save').addEventListener('click', async ()=>{
  if(!user) return alert('Primero entra con tu nombre');
  const r = await postAction({ action: 'save_progress', username: user, score: score, trees: treesPlanted, garbage: garbageCollected });
  if(r.ok){ alert('Progreso guardado.'); if(r.reset_client){ // reset client so another persona can play on same device
    resetClientToNewPlayer(); }
  } else alert(r.msg || 'Error guardando');
});

function resetClientToNewPlayer(){ // clear local game state and enable username input
  score = 0; garbageCollected = 0; treesPlanted = 0; garbageItems = []; trees = []; for(let i=0;i<6;i++) spawnGarbage(); updateUI(); document.getElementById('username').disabled = false; document.getElementById('btn_save').disabled = true; document.getElementById('username').value = '';
  user = null; user_id = null; inGame = false; document.getElementById('current_user').innerText = 'No hay jugador';
}

// Save and logout (same as save but forces reset and unlocks input)
document.getElementById('btn_save_logout').addEventListener('click', async ()=>{
  if(!user) return alert('No hay usuario activo');
  const r = await postAction({ action: 'save_progress', username: user, score: score, trees: treesPlanted, garbage: garbageCollected });
  if(r.ok){ alert('Guardado y sesión cerrada.'); resetClientToNewPlayer(); loadActionsToMap(); refreshLeaderboards(); }
});

// report real action using geolocation + mission
document.getElementById('btn_report_action').addEventListener('click', async ()=>{
  if(!user) return alert('Primero ingresa con tu nombre');
  const mission_id = document.getElementById('mission_select').value; if(!mission_id) return alert('Selecciona misión');
  if(!navigator.geolocation){ return alert('Geolocalización no disponible'); }
  navigator.geolocation.getCurrentPosition(async pos => {
    const lat = pos.coords.latitude; const lng = pos.coords.longitude;
    const r = await postAction({ action: 'register_action', username: user, mission_id: mission_id, lat: lat, lng: lng });
    if(r.ok){ if(r.approved){ alert('Acción registrada y aprobada. +'+r.power+' pts'); // update local display with server progress
        if(r.progress){ score = parseInt(r.progress.score); treesPlanted = parseInt(r.progress.trees); garbageCollected = parseInt(r.progress.garbage_collected); updateUI(); }
        loadActionsToMap(); refreshLeaderboards(); } else { alert('Acción enviada para revisión (no aprobada aún).'); }
    } else alert(r.msg||'Error');
  }, err => { alert('No se obtuvo ubicación: '+err.message); }, { enableHighAccuracy:true, timeout:8000 });
});

// communities
document.getElementById('btn_create_community').addEventListener('click', async ()=>{
  const name = document.getElementById('new_community_name').value.trim(); if(!name) return alert('Nombre vacío');
  const r = await postAction({ action:'create_community', name: name }); if(r.ok){ alert('Comunidad creada'); // add to select
    const sel = document.getElementById('community_list'); const o = document.createElement('option'); o.value=r.community.id; o.textContent=r.community.name; sel.appendChild(o); document.getElementById('new_community_name').value=''; }
  else alert(r.msg||'Error');
});

document.getElementById('btn_join_community').addEventListener('click', async ()=>{
  const cid = document.getElementById('community_list').value; if(!cid) return alert('Selecciona comunidad'); if(!user) return alert('Primero ingresa con tu nombre');
  const r = await postAction({ action:'join_community', username: user, community_id: cid }); if(r.ok){ alert('Te has unido a la comunidad'); refreshLeaderboards(); } else alert(r.msg||'Error');
});

// leaderboards
async function refreshLeaderboards(){ const r = await postAction({ action:'get_leaderboard' }); if(!r.ok) return; const users = r.users; const coms = r.communities; const uDiv = document.getElementById('leaderboard_users'); uDiv.innerHTML=''; users.forEach(u=>{ const d=document.createElement('div'); d.className='d-flex justify-content-between'; d.innerHTML=`<div>${u.username}</div><div>${u.score} pts</div>`; uDiv.appendChild(d); }); const cDiv = document.getElementById('leaderboard_coms'); cDiv.innerHTML=''; coms.forEach(c=>{ const d=document.createElement('div'); d.className='d-flex justify-content-between'; d.innerHTML=`<div>${c.name}</div><div>${c.score} pts</div>`; cDiv.appendChild(d); }); }

// initially load map script dynamically and initialize
function loadGoogleMaps(){ if(!GMAP_KEY || GMAP_KEY==='TU_GOOGLE_MAPS_API_KEY'){ console.warn('Google Maps API key not set'); document.getElementById('map').innerHTML='<div class="muted">Configura GOOGLE_MAPS_API_KEY en el archivo PHP para ver el mapa.</div>'; return; }
  const script = document.createElement('script'); script.src = `https://maps.googleapis.com/maps/api/js?key=${GMAP_KEY}&callback=initMap`; script.async = true; script.defer = true; document.head.appendChild(script);
}

loadGoogleMaps(); refreshLeaderboards(); // periodic refresh
setInterval(()=>{ refreshLeaderboards(); loadActionsToMap(); }, 20000);

// On page ready adjust canvas size
function fitCanvas(){ const containerWidth = document.querySelector('.left').clientWidth; const targetW = Math.min(Math.max(700, containerWidth), 1200); canvas.width = targetW; canvas.height = Math.round(targetW * 0.57); W = canvas.width; H = canvas.height; }
window.addEventListener('resize', fitCanvas); fitCanvas();

</script>
</body>
</html>
