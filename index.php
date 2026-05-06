<?php
// 1. LÄSNÄOLON TARKISTUS (Alustava luku sivun latautuessa)
$tila_tiedosto = "/var/www/html/olen_kotona.txt";
$isanta_kotona = (file_exists($tila_tiedosto) && trim(file_get_contents($tila_tiedosto)) === '1');
$isanta_status = $isanta_kotona ? '<span style="color:#00ff00;">● Paikalla</span>' : '<span style="color:#ff0000;">○ Poissa</span>';

// 2. LÄMPÖTILAT
$templogi = file_exists('templog.txt') ? file('templog.txt') : [];
$lampotilat = [];
foreach (array_reverse($templogi) as $rivi) {
    if (preg_match("/topic 'zigbee2mqtt\/([^']+)'/", $rivi, $nimi_m) && 
        preg_match('/"temperature":\s*([\d.]+)/', $rivi, $temp_m)) {
        $nimi = $nimi_m[1];
        if (!isset($lampotilat[$nimi])) {
            $lampotilat[$nimi] = $temp_m[1] . " &deg;C";
        }
    }
}

$sensorit = [
    'eteinen_liike' => ['x' => 210, 'y' => 440],
    'olohuone_liike'=> ['x' => 280, 'y' => 250],
    'xhuone_liike'  => ['x' => 280, 'y' => 530],
    'makkari_liike' => ['x' => 140, 'y' => 530],
    'parveke_liike' => ['x' => 280, 'y' =>  70],
    'keittio_liike' => ['x' => 100, 'y' => 200],
    'sauna_liike' =>   ['x' => 100, 'y' => 440],
    'wc_liike' =>      ['x' => 140, 'y' => 380],
    'sovi_auki' =>     ['x' => 300, 'y' => 440],
    'sovi_kiinni' =>   ['x' => 320, 'y' => 440],
    'uovi_auki' =>     ['x' => 330, 'y' => 440],
    'uovi_kiinni' =>   ['x' => 330, 'y' => 440],
    'orako_tila' =>   ['x' => 325, 'y' => 440]
    ];
// 3. VALVONNAN TILAN TARKISTUS
$valvonta_tiedosto = "/var/www/html/valvonta_paalla.txt";
$valvonta_paalla = (file_exists($valvonta_tiedosto) && trim(file_get_contents($valvonta_tiedosto)) === '1');

?>
<!DOCTYPE html>
<html lang="fi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>F55 Älykotivalvonta</title>
    <style>
        body { background-color: #121212; background-image: url('wetstone2.jpg');background-size: cover; background-attachment: fixed; color: white; font-family: sans-serif; margin: 0; padding: 10px; display: flex; flex-direction: column; align-items: center; transition: background-color 0.2s; }
        .map-container { position: relative; width: 100%; max-width: 400px; aspect-ratio: 400 / 600; background: url('F55_automaatio.svg') no-repeat; background-size: contain; background-position: center; }
        canvas { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
        .info-wrapper { width: 100%; max-width: 400px; display: flex; flex-direction: column; gap: 8px; margin-top: 5px; }
        
        .status-card { 
            background: rgba(30, 39, 46, 0.9); padding: 10px; border-radius: 8px; border-left: 5px solid #3498db;
            display: flex; justify-content: space-between; align-items: center; font-size: 1.1em;
        }

        .raportti-box { 
            background: rgba(44, 62, 80, 0.9); padding: 8px; border-radius: 8px; border-left: 5px solid #2ecc71; 
            display: flex; justify-content: space-between; align-items: center;
        }

        #alarm-btn {
            background: #27ae60; color: white; border: none; padding: 12px; border-radius: 5px; 
            font-weight: bold; cursor: pointer; width: 100%;
        }
        #alarm-btn.active { background: #e74c3c; animation: pulse 1.5s infinite; }
        @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(231, 76, 60, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(231, 76, 60, 0); } 100% { box-shadow: 0 0 0 0 rgba(231, 76, 60, 0); } }

        #camera-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: #000; z-index: 10000; flex-direction: column; }
        #camera-overlay iframe { width: 100%; flex-grow: 1; border: none; }
        #camera2-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: #000; z-index: 10000; flex-direction: column; }
        #camera2-overlay iframe { width: 100%; flex-grow: 1; border: none; }
        .close-btn { height: 60px; background: #c0392b; color: white; display: flex; justify-content: center; align-items: center; font-weight: bold; cursor: pointer; }
        .temp-table { background: rgba(30, 30, 30, 0.9); padding: 15px; border-radius: 8px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 8px 5px; border-bottom: 1px solid #333; }
        #wcam-toggle { cursor: pointer; padding: 5px; }
    </style>
</head>
<body>

<div id="camera-overlay">
    <div class="close-btn" onclick="toggleCameras()">SULJE KAMERAT [X]</div>
    <iframe id="camera-frame" src="about:blank" data-src="../sh_rulla.html"></iframe>
</div>

<div id="camera2-overlay">
    <div class="close-btn" onclick="toggleOvi()">SULJE KAMERAT [X]</div>
    <iframe id="camera2-frame" src="about:blank" data-src="../KA/index.php"></iframe>
</div>

<div class="map-container">
    <canvas id="sensorCanvas" width="400" height="600"></canvas>
</div>

<div class="info-wrapper">
    <div class="status-card">
        <div>Isäntä: <b id="isanta-status-teksti"><?php echo $isanta_status; ?></b></div>
        <div style="font-size: 0.7em; color: #888;">Live-seuranta</div>
    </div>

    <button id="alarm-btn" onclick="toggleAlarm()">AKTIVOI AUTOMAATTIVALVONTA</button>
    
    <div class="raportti-box">
        <div class="raportti-teksti">Viimeisin: <span id="viimeisin-tapahtuma">Päivitetään...</span></div>
        <div id="wcam-toggle" onclick="toggleCameras()"><img src="wcam.png" alt="Cams"></div>
        <div id="wcam2-toggle" onclick="toggleOvi()"><img src="wcam2.png" alt="Cams2"></div>
    </div>

    <div class="temp-table">
        <table>
            <?php foreach ($lampotilat as $laite => $arvo): ?>
            <tr><td><?php echo htmlspecialchars($laite); ?>:</td><td style="font-weight:bold; text-align: right; color:#ffff00;"><?php echo $arvo; ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<script>
const valvonta_tiedosto = "../valvonta_paalla.txt";    
const sensorit = <?php echo json_encode($sensorit); ?>;
let isantaKotona = <?php echo $isanta_kotona ? 'true' : 'false'; ?>;
const canvas = document.getElementById('sensorCanvas');
const ctx = canvas.getContext('2d');
let sensorData = {};
let alarmEnabled = <?php echo $valvonta_paalla ? 'true' : 'false'; ?>;
let lastUpdateStr = "";

// Ääni-asennus
const audioCtx = new (window.AudioContext || window.webkitAudioContext)();

// UUSI: Kolminkertainen hälytysääni
function playAlert() {
    let kerrat = 0;
    const toisto = setInterval(() => {
        const osc = audioCtx.createOscillator();
        const g = audioCtx.createGain();
        
        osc.connect(g);
        g.connect(audioCtx.destination);
        
        osc.type = "sawtooth"; 
        osc.frequency.value = 550; 
        
        g.gain.setValueAtTime(0, audioCtx.currentTime);
        g.gain.linearRampToValueAtTime(0.2, audioCtx.currentTime + 0.05); 
        g.gain.linearRampToValueAtTime(0, audioCtx.currentTime + 0.3);    
        
        osc.start();
        osc.stop(audioCtx.currentTime + 0.3);
        
        kerrat++;
        if (kerrat >= 3) clearInterval(toisto); 
    }, 500); 
}

function toggleAlarm() {
    alarmEnabled = !alarmEnabled; // Vaihtaa true -> false tai false -> true
    
    // Lähetetään 1 jos alarmEnabled on true, muuten 0
    const tilaArvo = alarmEnabled ? '1' : '0';
    
    fetch('aseta_valvonta.php?tila=' + tilaArvo)
    .then(response => {
        console.log("Valvonta asetettu tilaan: " + tilaArvo);
    });

    // Päivitetään napin ulkonäkö
    const btn = document.getElementById('alarm-btn');
    if(alarmEnabled) {
        btn.innerText = "VALVONTA AKTIIVINEN";
        btn.classList.add('active');
    } else {
        btn.innerText = "AKTIVOI AUTOMAATTIVALVONTA";
        btn.classList.remove('active');
    }
}

async function paivitaLasnaolo() {
    try {
        const r = await fetch('../olen_kotona.txt?t=' + Date.now());
        const tila = (await r.text()).trim();
        isantaKotona = (tila === '1');
        const statusElementti = document.getElementById('isanta-status-teksti');
        statusElementti.innerHTML = isantaKotona ? 
            '<span style="color:#00ff00;">● Paikalla</span>' : 
            '<span style="color:#ff0000;">○ Poissa</span>';
    } catch (e) { console.log("Tila-päivitys epäonnistui"); }
}

function doRealAlarm() {
    // Värinä (toimii vain jos näyttö on auki)
    if (navigator.vibrate) navigator.vibrate([500, 200, 500, 200, 500]);
    
    // Soitetaan uusi 3-osainen ääni
    playAlert();
    
    // Visuaalinen välähdys
    document.body.style.backgroundColor = "#8c0000";
    setTimeout(() => { document.body.style.backgroundColor = ""; }, 500);
}

function toggleCameras() {
    const o = document.getElementById('camera-overlay');
    const f = document.getElementById('camera-frame');
    if (o.style.display === 'flex') { o.style.display = 'none'; f.src = 'about:blank'; }
    else { o.style.display = 'flex'; f.src = f.getAttribute('data-src'); }
}

function toggleOvi() {
    const o = document.getElementById('camera2-overlay');
    const f = document.getElementById('camera2-frame');
    if (o.style.display === 'flex') { o.style.display = 'none'; f.src = 'about:blank'; }
    else { o.style.display = 'flex'; f.src = f.getAttribute('data-src'); }
}

async function paivitaData() {
    try {
        const r = await fetch('logi2.txt?t=' + Date.now());
        const t = await r.text();
        const rivit = t.trim().split('\n');

        if (rivit.length > 0) {
            const uusinRivi = rivit[rivit.length - 1];
            const aikaMatch = uusinRivi.match(/(\d{2}:\d{2}:\d{2})/);
            
            if (aikaMatch && aikaMatch[1] !== lastUpdateStr) {
                if (lastUpdateStr !== "") { 
                    const onorako = uusinRivi.includes("orako_liike");
                    if (onorako && alarmEnabled && !isantaKotona) {
                        doRealAlarm();
                    }
                }
                lastUpdateStr = aikaMatch[1];
                
                Object.keys(sensorit).forEach(n => {
                    if (uusinRivi.includes(n)) {
                        document.getElementById('viimeisin-tapahtuma').innerHTML = 
                            `<span style="color:#00ff00; font-weight:bold;">${aikaMatch[1]}</span> - ${n.replace('_liike', '')}`;
                    }
                });
            }
        }

        sensorData = {};
        rivit.reverse().forEach(rivi => { 
            Object.keys(sensorit).forEach(n => { 
                if (rivi.includes(n) && !sensorData[n]) {
                    const m = rivi.match(/(\d{2}:\d{2}:\d{2})/);
                    if (m) {
                        const [h, mi, s] = m[1].split(':').map(Number);
                        const d = new Date();
                        sensorData[n] = new Date(d.getFullYear(), d.getMonth(), d.getDate(), h, mi, s).getTime() / 1000;
                    }
                }
            });
        });
        piirra();
    } catch (e) {}
}

function piirra() {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    const nyt = Math.floor(Date.now() / 1000);
    
    Object.keys(sensorit).forEach(n => {
        const p = sensorit[n];
        const v = sensorData[n] || 0;
        const e = nyt - v;
        
        let c = v > 0 ? (e < 60 ? "#00ff00" : e < 300 ? "yellow" : e < 600 ? "#7777f0" : "#eb7190") : "black";

        if (n.includes('sovi') || n.includes('uovi') ) {
            if (v === 0) return; 
            
            ctx.beginPath();
            ctx.lineWidth = 3; 
            ctx.lineCap = "round";

            if (n.includes('kiinni')) {
                // KIINNI: Pystyviiva |
                ctx.strokeStyle = "#00ff00"; 
                ctx.moveTo(p.x, p.y - 20); 
                ctx.lineTo(p.x, p.y + 20);
            } else {
                // AUKI (molemmat): Vinoviiva \
                ctx.strokeStyle = "#ff0000";
                // Piirretään kalteva viiva siten, että yläpää on pystyviivan kohdalla (p.x) 
                // ja alapää kääntyy oikealle (p.x + 15)
                ctx.moveTo(p.x, p.y - 20); 
                ctx.lineTo(p.x + 20, p.y + 20);
            }
            
            ctx.stroke();

           // ctx.fillStyle = "white";
           // ctx.font = "bold 12px Arial";
           // ctx.textAlign = "center";
           // ctx.fillText(e + "s", p.x, p.y + 35);

        } 
        else if (n.includes('tila')){ 
            ctx.beginPath(); 
            ctx.arc(p.x, p.y, 8, 0, Math.PI*2); 
            ctx.fillStyle = c; 
            ctx.fill();
            ctx.lineWidth = 1; 
            ctx.strokeStyle = "#333"; 
            ctx.stroke();
            
            ctx.fillStyle = "white"; 
            ctx.font = "bold 14px Arial"; 
            ctx.textAlign = "center";
            ctx.fillText(v === 0 ? "--" : e + "s", p.x, p.y + 35);
        }
        
        else {
            // LIIKETUNNISTIMET
            ctx.beginPath(); 
            ctx.arc(p.x, p.y, 15, 0, Math.PI*2); 
            ctx.fillStyle = c; 
            ctx.fill();
            ctx.lineWidth = 3; 
            ctx.strokeStyle = "#333"; 
            ctx.stroke();
            
            ctx.fillStyle = "white"; 
            ctx.font = "bold 14px Arial"; 
            ctx.textAlign = "center";
            ctx.fillText(v === 0 ? "--" : e + "s", p.x, p.y + 35);
        }
    });
}

async function paivitaValvonnanTila() {
    try {
        const r = await fetch(valvonta_tiedosto + '?t=' + Date.now());
        const tila = (await r.text()).trim();
        alarmEnabled = (tila === '1');
        
        const btn = document.getElementById('alarm-btn');
        if(alarmEnabled) {
            btn.innerText = "VALVONTA AKTIIVINEN";
            btn.classList.add('active');
        } else {
            btn.innerText = "AKTIVOI AUTOMAATTIVALVONTA";
            btn.classList.remove('active');
        }
    } catch (e) { console.log("Valvontatilan päivitys epäonnistui"); }
}

setInterval(paivitaValvonnanTila, 5000);
setInterval(paivitaData, 2000);
setInterval(paivitaLasnaolo, 60000); 
paivitaData();
paivitaValvonnanTila();
</script>
</body>
</html>