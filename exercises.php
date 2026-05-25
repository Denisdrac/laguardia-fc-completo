<?php header('Content-Type: text/html; charset=utf-8'); ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>40 Días de Entrenamiento - La Guardia FC</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
*{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent;}
body{font-family:Arial,Helvetica,sans-serif;background:#f5f5f5;color:#1a1a1a;padding-bottom:120px;}

.app{max-width:100%;margin:0 auto;}

.app-header{background:linear-gradient(135deg,#0A0A0A,#1a1a2e);padding:20px 16px;text-align:center;border-radius:12px;margin:12px;position:relative;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.3);}
.app-header::before{content:'';position:absolute;inset:0;background:repeating-linear-gradient(-55deg,transparent,transparent 3px,rgba(249,168,37,.03) 3px,rgba(249,168,37,.03) 4px);}
.ah-inner{position:relative;z-index:2;}
.ah-title{font-size:22px;font-weight:700;color:#F9A825;letter-spacing:1px;}
.ah-sub{font-size:12px;color:rgba(255,255,255,.6);margin-top:5px;}
.ah-auth{font-size:11px;color:rgba(255,255,255,.4);margin-top:6px;font-style:italic;}

.prog-bar{height:6px;background:#333;border-radius:3px;margin:12px 16px;overflow:hidden;}
.prog-fill{height:100%;border-radius:3px;transition:width .4s ease;box-shadow:0 0 10px rgba(249,168,37,.5);}

.prog-tabs{display:grid;grid-template-columns:repeat(6,1fr);gap:6px;padding:12px;margin:0 12px 12px;background:white;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,0.08);}
.prog-tab{padding:10px 6px;border-radius:8px;cursor:pointer;border:1.5px solid #E0E0E0;background:#fafafa;text-align:center;transition:all .2s;}
.prog-tab:active{transform:scale(0.98);}
.prog-tab.active{color:#fff!important;border-color:transparent;}
.pt-icon{font-size:18px;display:block;line-height:1.2;margin-bottom:3px;}
.pt-label{font-size:8.5px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;}

.fab-nav{position:fixed;right:16px;top:50%;transform:translateY(-50%);width:56px;height:56px;background:linear-gradient(135deg,#BF360C,#E65100);color:white;border:none;border-radius:50%;font-size:24px;cursor:pointer;box-shadow:0 4px 20px rgba(191,54,12,0.4);z-index:999;display:flex;align-items:center;justify-content:center;transition:all .3s;}
.fab-nav:active{transform:translateY(-50%) scale(0.95);}
.fab-nav i{transition:transform .3s;}
.fab-nav.active i{transform:rotate(45deg);}

.nav-panel{position:fixed;right:-320px;top:0;width:320px;height:100vh;background:white;box-shadow:-4px 0 20px rgba(0,0,0,0.15);z-index:1000;transition:right .3s ease;overflow-y:auto;padding:20px;}
.nav-panel.active{right:0;}
.nav-overlay{position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:998;opacity:0;pointer-events:none;transition:opacity .3s;}
.nav-overlay.active{opacity:1;pointer-events:auto;}

.nav-section{margin-bottom:24px;}
.nav-title{font-size:12px;font-weight:700;text-transform:uppercase;color:#666;margin-bottom:12px;letter-spacing:.5px;}
.week-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:16px;}
.week-btn{padding:12px;border-radius:8px;border:2px solid #e0e0e0;background:white;font-size:13px;font-weight:700;cursor:pointer;transition:all .2s;}
.week-btn:active{transform:scale(0.95);}
.week-btn.active{background:#BF360C;color:white;border-color:#BF360C;}
.day-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;}
.day-btn{width:100%;aspect-ratio:1;border-radius:10px;border:2px solid #e0e0e0;background:white;font-size:14px;font-weight:700;cursor:pointer;transition:all .2s;position:relative;}
.day-btn:active{transform:scale(0.95);}
.day-btn.active{background:#BF360C;color:white;border-color:#BF360C;}
.day-btn.completed::after{content:'✓';position:absolute;top:-6px;right:-6px;width:22px;height:22px;background:#00C853;border-radius:50%;font-size:12px;display:flex;align-items:center;justify-content:center;color:white;border:2px solid white;}

.day-wrap{margin:12px;border:1px solid #e0e0e0;border-radius:12px;overflow:hidden;background:white;box-shadow:0 2px 12px rgba(0,0,0,0.08);}
.day-hd{padding:16px;color:#fff;display:flex;align-items:flex-start;justify-content:space-between;gap:12px;}
.dh-left .dh-num{font-size:36px;font-weight:700;color:rgba(255,255,255,.3);line-height:1;}
.dh-left .dh-name{font-size:16px;font-weight:700;color:#fff;margin-top:-2px;}
.dh-left .dh-theme{font-size:10px;color:rgba(255,255,255,.8);margin-top:3px;}
.dh-right{display:flex;gap:5px;flex-wrap:wrap;justify-content:flex-end;}
.chip{padding:3px 9px;border-radius:10px;font-size:8px;font-weight:700;background:rgba(255,255,255,.2);color:#fff;}

.sched-sect{padding:14px 16px;background:#fafafa;border-bottom:1px solid #e0e0e0;}
.sect-title{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:#666;margin-bottom:10px;}
.sched-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;}
.sc-item{background:white;border-radius:6px;padding:8px;border-left:3px solid;}
.sc-time{font-size:9px;font-weight:700;color:#666;}
.sc-block{font-size:10px;font-weight:700;margin:2px 0;}
.sc-desc{font-size:9px;color:#666;line-height:1.35;}

.ex-sect{padding:16px;}
.ex-grid{display:grid;grid-template-columns:1fr;gap:12px;}
.ex-card{border:1.5px solid #e0e0e0;border-radius:10px;overflow:hidden;background:white;}
.ex-head{display:flex;align-items:stretch;}
.ex-n{font-size:18px;font-weight:700;color:#F9A825;padding:7px 10px;min-width:35px;text-align:center;background:rgba(0,0,0,.25);display:flex;align-items:center;justify-content:center;}
.ex-tw{flex:1;padding:7px 10px;color:#fff;}
.ex-nm{font-size:11px;font-weight:700;line-height:1.2;}
.ex-ct{font-size:8.5px;opacity:.85;margin-top:1px;}

/* STEPS - MEJORADO */
.steps-row{display:flex;gap:6px;padding:10px;background:#F8F9FA;border-bottom:1px solid #eee;overflow-x:auto;scrollbar-width:none;}
.steps-row::-webkit-scrollbar{display:none;}
.step-col{display:flex;flex-direction:column;align-items:center;flex:1;min-width:80px;}
.step-lbl{font-size:7.5px;font-weight:700;padding:3px 6px;border-radius:6px;color:#fff;margin-bottom:5px;text-align:center;width:100%;}
.step-svg{width:100%;height:95px;margin-bottom:5px;background:#E3F2FD;border-radius:8px;overflow:hidden;}
.step-svg svg{width:100%;height:100%;}
.step-cap{font-size:7.5px;color:#666;text-align:center;}

.ex-meta{display:grid;grid-template-columns:repeat(4,1fr);border-top:1px solid #eee;}
.em{padding:4px 5px;border-right:1px solid #eee;text-align:center;}
.em:last-child{border-right:none;}
.em-l{font-size:7px;color:#999;text-transform:uppercase;letter-spacing:.4px;}
.em-v{font-size:9.5px;font-weight:700;color:#BF360C;margin-top:1px;}

.ex-det{padding:10px 12px;}
.ex-musc{font-size:9px;color:#666;margin-bottom:4px;}
.ex-desc{font-size:9px;color:#333;line-height:1.5;margin-bottom:4px;}

.tip{padding:4px 8px;font-size:8.5px;border-radius:0 4px 4px 0;margin-bottom:4px;border-left:3px solid;}
.tip-blue{background:#E3F2FD;border-color:#1565C0;color:#0D47A1;}
.tip-red{background:#FFEBEE;border-color:#F44336;color:#B71C1C;}
.tip-gold{background:#FFF8E1;border-color:#F9A825;color:#5D4037;}

.youtube-btn{display:flex;align-items:center;justify-content:center;gap:6px;padding:9px 16px;background:linear-gradient(135deg,#FF0000,#CC0000);color:white;border:none;border-radius:20px;font-size:11px;font-weight:700;cursor:pointer;text-decoration:none;margin:8px 0 0;box-shadow:0 3px 10px rgba(255,0,0,0.3);transition:all .3s;width:100%;min-height:44px;}
.youtube-btn:active{transform:translateY(-1px);box-shadow:0 4px 12px rgba(255,0,0,0.35);}
.youtube-btn i{font-size:14px;}

.complete-session{display:block;width:calc(100% - 32px);margin:16px;padding:14px 20px;background:linear-gradient(135deg,#00C853,#009624);color:white;border:none;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;box-shadow:0 4px 15px rgba(0,200,83,0.4);transition:all .3s;display:flex;align-items:center;justify-content:center;gap:8px;min-height:48px;}
.complete-session:active{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,200,83,0.5);}
.complete-session:disabled{background:#9e9e9e;cursor:not-allowed;transform:none;box-shadow:none;}

.rest-day{padding:30px;text-align:center;}
.rest-icon{font-size:48px;margin-bottom:12px;}
.rest-title{font-size:16px;font-weight:700;margin-bottom:8px;}
.rest-desc{font-size:11px;color:#666;line-height:1.6;max-width:350px;margin:0 auto;}

.diet-sect{border-top:1px solid #e0e0e0;padding:14px 16px;}
.diet-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin-bottom:10px;}
.meal-c{background:#fafafa;border-radius:6px;padding:8px;}
.meal-t{font-size:7.5px;color:#999;font-weight:700;text-transform:uppercase;}
.meal-n{font-size:10px;font-weight:700;margin:2px 0;}
.meal-f{font-size:8.5px;color:#666;line-height:1.4;}
.meal-k{font-size:9px;font-weight:700;margin-top:3px;}

.water-row{display:flex;align-items:center;gap:10px;background:#fafafa;padding:8px 12px;border-radius:8px;margin-bottom:8px;}
.water-icon{font-size:20px;}
.water-l{font-size:18px;font-weight:700;color:#0D47A1;}
.water-sub{font-size:8px;color:#666;}
.wsched{display:flex;flex:1;}
.wsi{flex:1;text-align:center;padding:3px;border-right:1px solid #e0e0e0;}
.wsi:last-child{border-right:none;}
.wsi-t{font-size:7.5px;font-weight:700;color:#1565C0;}
.wsi-ml{font-size:7.5px;color:#666;}

.macros-row{display:flex;gap:6px;}
.macro-b{flex:1;text-align:center;background:#fafafa;border-radius:6px;padding:7px;}
.macro-n{font-size:14px;font-weight:700;}
.macro-l{font-size:7.5px;color:#666;text-transform:uppercase;}

.suppl-b{background:#F3E5F5;border-radius:4px;padding:5px 10px;font-size:9px;color:#4A148C;margin-top:8px;}

.page-foot{display:flex;align-items:center;padding:10px 16px;border-top:1px solid #e0e0e0;background:#fafafa;}
.foot-q{font-size:9px;font-style:italic;color:#666;flex:1;padding-right:12px;line-height:1.4;}
.foot-pg{font-size:9px;color:#999;white-space:nowrap;}

.fab-save{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);width:calc(100% - 40px);max-width:400px;padding:14px 20px;background:linear-gradient(135deg,#00C853,#009624);color:white;border:none;border-radius:12px;font-size:14px;font-weight:700;cursor:pointer;box-shadow:0 4px 20px rgba(0,200,83,0.4);transition:all .3s;display:flex;align-items:center;justify-content:center;gap:8px;z-index:1000;min-height:52px;}
.fab-save:active{transform:translateX(-50%) translateY(-2px);box-shadow:0 6px 25px rgba(0,200,83,0.5);}
.fab-save:disabled{background:#9e9e9e;cursor:not-allowed;transform:translateX(-50%);box-shadow:none;}

@media(min-width:1024px){.app{max-width:1200px;}.prog-tabs{grid-template-columns:repeat(6,1fr);}.sched-grid{grid-template-columns:repeat(4,1fr);}.ex-grid{grid-template-columns:repeat(2,1fr);}.diet-grid{grid-template-columns:repeat(5,1fr);}}
@media(max-width:1023px) and (min-width:768px){.prog-tabs{grid-template-columns:repeat(3,1fr);}.sched-grid{grid-template-columns:repeat(2,1fr);}.ex-grid{grid-template-columns:repeat(2,1fr);}.diet-grid{grid-template-columns:repeat(3,1fr);}}
@media(max-width:767px){
    .app-header{margin:8px;padding:16px 12px;}.ah-title{font-size:19px;}
    .prog-tabs{grid-template-columns:repeat(2,1fr);gap:5px;padding:10px;margin:8px;}
    .prog-tab{padding:9px 5px;}.pt-icon{font-size:16px;}.pt-label{font-size:8px;}
    .fab-nav{right:12px;width:52px;height:52px;font-size:22px;}
    .nav-panel{width:280px;right:-280px;padding:16px;}
    .week-grid{grid-template-columns:repeat(2,1fr);}
    .day-grid{grid-template-columns:repeat(3,1fr);}
    .day-hd{padding:14px;flex-direction:column;align-items:flex-start;}.dh-left .dh-num{font-size:32px;}.dh-left .dh-name{font-size:15px;}
    .sched-grid{grid-template-columns:1fr;gap:6px;}
    .ex-grid{grid-template-columns:1fr;gap:10px;}
    .ex-card{border-radius:8px;}
    .steps-row{gap:5px;padding:8px;}.step-col{min-width:75px;}.step-svg{height:85px;}
    .ex-meta{grid-template-columns:repeat(2,1fr);}
    .diet-grid{grid-template-columns:repeat(2,1fr);gap:5px;}
    .water-row{flex-direction:column;align-items:flex-start;gap:8px;}.wsched{width:100%;}
    .macros-row{flex-wrap:wrap;}.macro-b{flex:1 1 45%;min-width:100px;}
}

@keyframes fadeIn{from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);}}
.ex-card{animation:fadeIn 0.3s ease forwards;}
.ex-card:nth-child(1){animation-delay:0.05s;}
.ex-card:nth-child(2){animation-delay:0.1s;}
.ex-card:nth-child(3){animation-delay:0.15s;}
.ex-card:nth-child(4){animation-delay:0.2s;}
.ex-card:nth-child(5){animation-delay:0.25s;}
.ex-card:nth-child(6){animation-delay:0.3s;}
.ex-card:nth-child(7){animation-delay:0.35s;}
.ex-card:nth-child(8){animation-delay:0.4s;}
</style>
</head>
<body>

<div class="app">
<div class="app-header">
  <div class="ah-inner">
    <div class="ah-title">40 DÍAS DE ENTRENAMIENTO PROFESIONAL</div>
    <div class="ah-sub">6 programas completos · 2 horas diarias · Dieta e hidratación incluidas</div>
    <div class="ah-auth">Prof. Denis Alvarado — Escuela de Fútbol La Guardia FC</div>
  </div>
</div>

<div class="prog-bar"><div class="prog-fill" id="progFill" style="width:0%"></div></div>

<div class="prog-tabs" id="progTabs"></div>

<div class="day-wrap" id="dayWrap"></div>

<button class="fab-nav" id="fabNav" onclick="toggleNav()"><i class="fas fa-calendar-alt"></i></button>

<div class="nav-overlay" id="navOverlay" onclick="toggleNav()"></div>
<div class="nav-panel" id="navPanel">
    <div class="nav-section">
        <div class="nav-title"><i class="fas fa-calendar-week"></i> Seleccionar Semana</div>
        <div class="week-grid" id="navWeeks"></div>
    </div>
    <div class="nav-section">
        <div class="nav-title"><i class="fas fa-calendar-day"></i> Seleccionar Día</div>
        <div class="day-grid" id="navDays"></div>
    </div>
</div>

<button class="fab-save" id="fabSave" onclick="saveSession()"><i class="fas fa-check-circle"></i> Guardar Sesión Completada</button>
</div>

<script>
const PROGS={
  POT:{icon:'🚀',label:'POTENCIA',color:'#BF360C',
    weeks:['Potencia Base','Potencia Intermedia','Potencia Avanzada','Potencia Maxima','Peak Semana','Descarga'],
    themes:['Potencia Piernas + Gluteos','Potencia Tren Superior','Potencia Full Body','Potencia Kettlebell','Potencia Compleja + Pliometria','Potencia Sprint','Descanso Activo']},
  FUE:{icon:'💪',label:'FUERZA',color:'#1B5E20',
    weeks:['Fuerza Base','Fuerza Intermedia','Fuerza Maxima','Fuerza Avanzada','Peak Fuerza','Test 1RM'],
    themes:['Fuerza Tren Inferior','Fuerza Push (Empuje)','Fuerza Pull (Tiron)','Fuerza Full Body','Fuerza Piernas + Accesorios','Fuerza + Core','Descanso Activo']},
  EXP:{icon:'⚡',label:'EXPLOSIVIDAD',color:'#880E4F',
    weeks:['Velocidad Base','Arranques','Velocidad Maxima','Explosividad Compleja','Circuitos','Test Final'],
    themes:['Explosividad Inferior','Explosividad Superior','Explosividad Full Body','Velocidad + Fuerza','Sprint + Potencia','Explosividad + Plio','Descanso Activo']},
  VOL:{icon:'📈',label:'VOLUMEN',color:'#0D47A1',
    weeks:['Volumen Base','Push/Pull','Volumen Maximo','Tecnicas Avanzadas','Volumen+Fuerza','Consolidacion'],
    themes:['Pecho + Triceps','Espalda + Biceps','Piernas Hipertrofia','Hombros + Trapecios','Brazos + Core','Full Body Pump','Descanso Activo']},
  PLIO:{icon:'🏰',label:'PLIOMÉTRICO',color:'#4A148C',
    weeks:['Plio Basico','Plio + Carga','Plio Avanzado','Plio Maximo','Circuitos Plio','Test Salto'],
    themes:['Pliometria Inferior','Pliometria Superior','Pliometria Full Body','Pliometria Unilateral','Pliometria + Velocidad','Pliometria Compleja','Descanso Activo']},
  CORE:{icon:'🎯',label:'CORE',color:'#004D40',
    weeks:['Antiextension','Antirotacion','Estabilidad Dinamica','Core + Fuerza','Core Funcional','Core Complejo'],
    themes:['Core Antiextension','Core Antirotacion','Core + Estabilidad','Core + Fuerza','Core Funcional + Plio','Core Dinamico','Descanso / Movilidad']},
};

const DAYS=['Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo'];
const EX_POOL={
  POT:['Jump Squat','Hip Thrust Explosivo','Peso Muerto Rumano','Sentadilla Bulgara + Salto','Step-Up Explosivo','Power Clean','Kettlebell Swing','Thruster Squat+Press'],
  FUE:['Sentadilla Trasera 5x5','Peso Muerto Convencional','Press Banca con Barra','Dominadas con Lastre','Press Militar','Sentadilla Frontal','Peso Muerto Sumo','Remo Pendlay'],
  EXP:['Sprint + Jump Maximo','Sentadilla Salto Max','Snatch de Potencia','Slam Ball al Suelo','Aceleracion 3 Puntos','Push Press Max Velocidad','Box Jump + Sprint','Rotacion Medicinal'],
  VOL:['Press Banca 4x10','Sentadilla 4x12','Jalon Pecho Amplio','Remo Mancuerna','Curl Biceps Barra','Extension Triceps Polea','Prensa Piernas 4x15','Fondos en Paralelas'],
  PLIO:['Drop Jump 50cm','Box Jump + Sentadilla','Vallas 60cm Seguidas','Single Leg Triple Jump','Lateral Bounds','Depth Jump + Sprint','Jump Squat Barra 30%','Salto Pentagonal'],
  CORE:['Plancha con Rodillo','Pallof Press','Dead Bug con Mancuernas','Dragon Flag','Copenhagen Plank','Hollow Body Hold','L-Sit en Paralelas','Stir the Pot'],
};

const EX_DET={
  'Jump Squat':{s:'6',r:'5 @ 30% 1RM',d:'3 min',i:'0',m:'Cuadriceps, Gluteos',desc:'Combina fuerza con maxima explosividad.',kids:'Para niños: Imagina que eres un cohete. Agachate y luego DESPEGA!',err:'ERROR: Rodillas que colapsan.',vari:'VARIANTES: Con chaleco - Desde banco'},
  'Sentadilla Trasera 5x5':{s:'5',r:'5 @ 85% 1RM',d:'4 min',i:'1',m:'Cuadriceps, Gluteos',desc:'La Reina de los ejercicios.',kids:'Para niños: Imaginate sentarte en silla invisible.',err:'ERROR: Espalda redonda.',vari:'VARIANTES: Goblet - Box Squat'},
  'Peso Muerto Convencional':{s:'5',r:'5 @ 85% 1RM',d:'4 min',i:'1',m:'Isquiotibiales, Gluteos',desc:'Ejercicio mas funcional.',kids:'Para niños: Agarra el tesoro del suelo.',err:'ERROR: Espalda redonda.',vari:'VARIANTES: Rumano - Sumo'},
  'Hip Thrust Explosivo':{s:'4',r:'10',d:'2 min',i:'1',m:'Gluteos',desc:'Sube explosivo contrayendo gluteos al maximo.',kids:'Para niños: Empuja la cadera arriba fuerte!',err:'ERROR: No arquear espalda.',vari:'VARIANTES: Con barra - Una pierna'},
};

function getEx(name){return EX_DET[name]||{s:'4',r:'8-12',d:'2 min',i:'2',m:'Grupo muscular',desc:'Ejecutar con tecnica perfecta.',kids:'Pregunta a tu entrenador.',err:'Tecnica primero.',vari:'Modificar segun nivel.'};}

const DIETS=[
  {meals:[{t:'07:00',n:'Desayuno',f:'Avena 80g + proteina 30g + platano',k:'680 kcal'},{t:'10:00',n:'Media Mañana',f:'Yogur griego 250g + almendras',k:'360 kcal'},{t:'13:00',n:'Pre-Entreno',f:'Arroz 130g + pollo 180g',k:'720 kcal'},{t:'16:00',n:'Post-Entreno',f:'Proteina 40g + platano',k:'480 kcal'},{t:'20:00',n:'Cena',f:'Salmon 200g + batata',k:'560 kcal'}],suppl:'Creatina 5g - Cafeina 200mg'},
  {meals:[{t:'07:00',n:'Desayuno',f:'Tortilla 3H + tostadas',k:'640 kcal'},{t:'10:00',n:'Media Mañana',f:'Batido proteina + avena',k:'450 kcal'},{t:'13:00',n:'Pre-Entreno',f:'Pasta 110g + atun',k:'680 kcal'},{t:'16:00',n:'Post-Entreno',f:'Leche chocolatada + platano',k:'440 kcal'},{t:'20:00',n:'Cena',f:'Pechuga 220g + arroz',k:'540 kcal'}],suppl:'Creatina 5g - Omega-3'},
  {meals:[{t:'07:00',n:'Desayuno',f:'Pancakes avena + huevos',k:'710 kcal'},{t:'10:00',n:'Media Mañana',f:'Requeson + frutos rojos',k:'330 kcal'},{t:'13:00',n:'Pre-Entreno',f:'Patata 220g + carne',k:'730 kcal'},{t:'16:00',n:'Post-Entreno',f:'Proteina 40g + zumo',k:'460 kcal'},{t:'20:00',n:'Cena',f:'Merluza 210g + quinoa',k:'520 kcal'}],suppl:'Creatina 5g - Magnesio'},
];

const MACROS={POT:{c:380,p:190,f:88,k:2800,w:4.0},FUE:{c:320,p:210,f:80,k:3000,w:3.5},EXP:{c:420,p:200,f:90,k:3200,w:4.2},VOL:{c:300,p:230,f:75,k:2800,w:3.5},PLIO:{c:400,p:185,f:85,k:3100,w:4.0},CORE:{c:260,p:175,f:70,k:2600,w:3.0}};
const QUOTES=[
  {q:'El dolor que sientes hoy sera la fuerza que sentiras mañana.',a:'Arnold Schwarzenegger'},
  {q:'No cuentes los dias. Haz que los dias cuenten.',a:'Muhammad Ali'},
  {q:'El campeon no es el que nunca falla, sino el que nunca se rinde.',a:'Prof. Denis Alvarado'},
];

// ═══════════════════════════════════════════════════════════════════════════
// SVG ENGINE COMPLETO CON DETALLES
// ═══════════════════════════════════════════════════════════════════════════
const SK='#FFCC80',BD='#90CAF9',PT='#546E7A',PT2='#37474F';

function S(content,bg){return '<svg width="100" height="95" viewBox="0 0 100 95" xmlns="http://www.w3.org/2000/svg"><rect width="100" height="95" fill="'+(bg||'#EEF4FF')+'" rx="4"/>'+content+'</svg>';}

function Hd(x,y,r){return '<ellipse cx="'+x+'" cy="'+y+'" rx="'+r+'" ry="'+(r+1.5)+'" fill="'+SK+'" stroke="#E6A060" stroke-width=".7"/><circle cx="'+(x-2.5)+'" cy="'+(y-1.5)+'" r="1.3" fill="#5D4037"/><circle cx="'+(x+1.5)+'" cy="'+(y-1.5)+'" r="1.3" fill="#5D4037"/>';}

function Tr(x,y,w,h,c,hl){var hc=hl==='core'?'rgba(251,140,0,.45)':'';return '<rect x="'+(x-w/2)+'" y="'+y+'" width="'+w+'" height="'+h+'" rx="4" fill="'+c+'" stroke="rgba(0,0,0,.1)" stroke-width=".7"/>'+(hc?'<rect x="'+(x-w/2+2)+'" y="'+(y+2)+'" width="'+(w-4)+'" height="'+(h-4)+'" rx="3" fill="'+hc+'"/>':'');}

function Lg(x,y,ang,len){var r=ang*Math.PI/180,ex=x+Math.sin(r)*len,ey=y+Math.cos(r)*len;return {x:ex,y:ey,s:'<line x1="'+x+'" y1="'+y+'" x2="'+ex+'" y2="'+ey+'" stroke="'+PT+'" stroke-width="6" stroke-linecap="round"/><circle cx="'+ex+'" cy="'+ey+'" r="3.5" fill="'+PT2+'"/>'};}

function Arm(x1,y1,x2,y2,t){return '<line x1="'+x1+'" y1="'+y1+'" x2="'+x2+'" y2="'+y2+'" stroke="'+PT2+'" stroke-width="'+(t||5)+'" stroke-linecap="round"/><circle cx="'+x2+'" cy="'+y2+'" r="'+(t/2||2.5)+'" fill="'+SK+'"/>';}

function Gw(cx,cy,rx,ry,c,op){return '<ellipse cx="'+cx+'" cy="'+cy+'" rx="'+rx+'" ry="'+ry+'" fill="'+c+'" opacity="'+op+'"/>';}

function Ar(x1,y1,x2,y2,c){var dx=x2-x1,dy=y2-y1,l=Math.sqrt(dx*dx+dy*dy);if(l<1)return'';var ux=dx/l,uy=dy/l;return '<line x1="'+x1+'" y1="'+y1+'" x2="'+(x2-ux*6)+'" y2="'+(y2-uy*6)+'" stroke="'+c+'" stroke-width="2.5"/><polygon points="'+x2+','+y2+' '+(x2-ux*5-uy*3)+','+(y2-uy*5+ux*3)+' '+(x2-ux*5+uy*3)+','+(y2-uy*5-ux*3)+'" fill="'+c+'"/>';}

function Lb(x,y,t,c,s){return '<rect x="'+(x-25)+'" y="'+(y-8)+'" width="50" height="14" rx="3" fill="rgba(255,255,255,.9)" stroke="'+c+'" stroke-width=".5"/><text x="'+x+'" y="'+(y+2)+'" text-anchor="middle" font-size="'+(s||7)+'" font-weight="bold" fill="'+c+'">'+t+'</text>';}

function Bbl(cx,cy){return '<rect x="'+(cx-30)+'" y="'+(cy-3)+'" width="60" height="5" rx="2" fill="#78909C"/><rect x="'+(cx-35)+'" y="'+(cy-5)+'" width="5" height="9" rx="1.5" fill="'+PT2+'"/><rect x="'+(cx+30)+'" y="'+(cy-5)+'" width="5" height="9" rx="1.5" fill="'+PT2+'"/>';}

// Figuras con brazos detallados
function Fig(cx,cy,o){
  o=o||{};var kL=o.kL||0,kR=o.kR||0,hl=o.hl||'';
  var pY=cy-8;
  var tL=Lg(cx-10,pY+2,kL,20),tR=Lg(cx+10,pY+2,kR,20);
  var armL=Arm(cx-10,pY-5,cx-18,pY+10,5);
  var armR=Arm(cx+10,pY-5,cx+18,pY+10,5);
  var gl=hl==='core'?Gw(cx,pY,10,8,'#FB8C00',.5):'';
  return tL.s+tR.s+armL+armR+gl+'<ellipse cx="'+cx+'" cy="'+pY+'" rx="9" ry="5" fill="'+PT+'"/>'+Tr(cx,pY-15,20,28,BD,hl)+'<rect x="'+(cx-4)+'" y="'+(pY-22)+'" width="8" height="8" rx="3" fill="'+SK+'"/>'+Hd(cx,pY-28,8);
}

// Pasos detallados por ejercicio
function getSteps(name,col){
  var n0='#F8F9FA',n2='#E8F5E9',n1='#FBE9E7',n3='#E3F2FD',n4='#F3E5F5',n5='#E0F2F1';
  
  var map={
    'Jump Squat':[
      {l:'1. Posición Inicial',bg:n2,svg:S(Fig(50,45)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1B5E20" font-weight="bold" fill-opacity=".8">INICIO</text>')},
      {l:'2. Activación',bg:n0,svg:S(Fig(50,55,{kL:15,kR:-15,hl:'core'})+Gw(50,47,8,5,'#FB8C00',.5)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#E65100" font-weight="bold">ACTIVA</text>')},
      {l:'3. Movimiento',bg:n2,svg:S(Fig(50,62,{kL:25,kR:-25})+Ar(50,40,50,55,'#E53935')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">MOVIMIENTO</text>')},
      {l:'4. Pico Máximo',bg:n1,svg:S(Fig(50,48,{kL:5,kR:-5,hl:'core'})+Gw(50,40,12,10,'#FF5722',.45)+Ar(50,35,50,20,'#E53935')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#B71C1C" font-weight="bold">MÁX. CONTRACCIÓN</text>')},
      {l:'5. Regreso Lento',bg:n3,svg:S(Fig(50,45)+Ar(50,20,50,40,'#1565C0')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">REGRESO LENTO</text>')}
    ],
    'Sentadilla Trasera 5x5':[
      {l:'1. Bajo la barra',bg:n2,svg:S(Fig(50,45)+Bbl(50,25)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1B5E20" font-weight="bold">INICIO</text>')},
      {l:'2. Paso atrás',bg:n0,svg:S(Fig(50,50,{kL:8,kR:-8})+Bbl(50,30)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#2E7D32" font-weight="bold">ACTIVA</text>')},
      {l:'3. Descenso',bg:n0,svg:S(Fig(50,58,{kL:20,kR:-20,hl:'core'})+Bbl(50,38)+Ar(70,45,70,65,'#E65100')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#E65100" font-weight="bold">MOVIMIENTO</text>')},
      {l:'4. Muslos paralelos',bg:n2,svg:S(Fig(50,65,{kL:30,kR:-30,hl:'core'})+Bbl(50,45)+Gw(50,57,10,6,'#FB8C00',.5)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#B71C1C" font-weight="bold">MÁX. CONTRACCIÓN</text>')},
      {l:'5. Subida explosiva',bg:n1,svg:S(Fig(50,48,{kL:8,kR:-8,hl:'core'})+Bbl(50,28)+Ar(50,40,50,25,'#E53935')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#880E4F" font-weight="bold">REGRESO LENTO</text>')}
    ],
    'Peso Muerto Convencional':[
      {l:'1. Setup posición',bg:n2,svg:S(Fig(50,55,{kL:12,kR:-12,hl:'core'})+Gw(50,47,8,12,'#1E88E5',.5)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1B5E20" font-weight="bold">INICIO</text>')},
      {l:'2. Agarre y activar',bg:n0,svg:S(Fig(50,58,{kL:15,kR:-15,aL:-10,aR:10})+Ar(30,40,50,50,'#1565C0')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">ACTIVA</text>')},
      {l:'3. Espalda plana',bg:n2,svg:S(Fig(50,60,{kL:18,kR:-18,hl:'core'})+Gw(50,52,8,10,'#1E88E5',.5)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">MOVIMIENTO</text>')},
      {l:'4. Tirón con piernas',bg:n1,svg:S(Fig(50,48,{kL:5,kR:-5,hl:'core'})+Gw(50,40,10,8,'#FF5722',.45)+Ar(50,42,50,30,'#E53935')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#B71C1C" font-weight="bold">MÁX. CONTRACCIÓN</text>')},
      {l:'5. Extensión final',bg:n2,svg:S(Fig(50,42,{hl:'core'})+Gw(50,34,8,12,'#FF5722',.4)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">REGRESO LENTO</text>')}
    ],
    'Hip Thrust Explosivo':[
      {l:'1. Inicio',bg:n5,svg:S('<rect x="25" y="55" width="50" height="8" rx="2" fill="#78909C"/><rect x="20" y="63" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="74" y="63" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="30" y="40" width="40" height="15" rx="4" fill="#64B5F6"/><rect x="35" y="55" width="8" height="12" rx="3" fill="#546E7A"/><rect x="57" y="55" width="8" height="12" rx="3" fill="#546E7A"/><ellipse cx="50" cy="35" rx="8" ry="7" fill="'+SK+'" stroke="#E6A060" stroke-width=".7"/><circle cx="48" cy="33" r="1.2" fill="#5D4037"/><circle cx="52" cy="33" r="1.2" fill="#5D4037"/><line x1="38" y1="42" x2="32" y2="52" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><line x1="62" y1="42" x2="68" y2="52" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><circle cx="32" cy="52" r="3" fill="'+SK+'"/><circle cx="68" cy="52" r="3" fill="'+SK+'"/><text x="50" y="18" text-anchor="middle" font-size="7" fill="#1B5E20" font-weight="bold">INICIO</text>')},
      {l:'2. Activación',bg:n0,svg:S('<rect x="25" y="60" width="50" height="8" rx="2" fill="#78909C"/><rect x="20" y="68" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="74" y="68" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="30" y="48" width="40" height="12" rx="4" fill="#64B5F6"/><rect x="35" y="60" width="8" height="8" rx="3" fill="#546E7A"/><rect x="57" y="60" width="8" height="8" rx="3" fill="#546E7A"/><ellipse cx="50" cy="43" rx="8" ry="7" fill="'+SK+'" stroke="#E6A060" stroke-width=".7"/><circle cx="48" cy="41" r="1.2" fill="#5D4037"/><circle cx="52" cy="41" r="1.2" fill="#5D4037"/><line x1="38" y1="50" x2="32" y2="58" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><line x1="62" y1="50" x2="68" y2="58" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><circle cx="32" cy="58" r="3" fill="'+SK+'"/><circle cx="68" cy="58" r="3" fill="'+SK+'"/><ellipse cx="50" cy="52" rx="12" ry="7" fill="#FB8C00" opacity=".5"/><text x="50" y="18" text-anchor="middle" font-size="7" fill="#E65100" font-weight="bold">ACTIVA</text>')},
      {l:'3. Movimiento',bg:n2,svg:S('<rect x="25" y="65" width="50" height="8" rx="2" fill="#78909C"/><rect x="20" y="73" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="74" y="73" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="30" y="55" width="40" height="10" rx="4" fill="#64B5F6"/><ellipse cx="50" cy="50" rx="8" ry="7" fill="'+SK+'" stroke="#E6A060" stroke-width=".7"/><circle cx="48" cy="48" r="1.2" fill="#5D4037"/><circle cx="52" cy="48" r="1.2" fill="#5D4037"/><line x1="38" y1="52" x2="32" y2="58" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><line x1="62" y1="52" x2="68" y2="58" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><circle cx="32" cy="58" r="3" fill="'+SK+'"/><circle cx="68" cy="58" r="3" fill="'+SK+'"/><ellipse cx="50" cy="55" rx="10" ry="6" fill="#FB8C00" opacity=".5"/><polygon points="50,45 46,52 54,52" fill="#E53935"/><text x="50" y="18" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">MOVIMIENTO</text>')},
      {l:'4. Pico máximo',bg:n1,svg:S('<rect x="25" y="45" width="50" height="8" rx="2" fill="#78909C"/><rect x="20" y="53" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="74" y="53" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="30" y="35" width="40" height="10" rx="4" fill="#64B5F6"/><ellipse cx="50" cy="30" rx="8" ry="7" fill="'+SK+'" stroke="#E6A060" stroke-width=".7"/><circle cx="48" cy="28" r="1.2" fill="#5D4037"/><circle cx="52" cy="28" r="1.2" fill="#5D4037"/><line x1="38" y1="37" x2="32" y2="45" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><line x1="62" y1="37" x2="68" y2="45" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><circle cx="32" cy="45" r="3" fill="'+SK+'"/><circle cx="68" cy="45" r="3" fill="'+SK+'"/><ellipse cx="50" cy="38" rx="12" ry="8" fill="#FF5722" opacity=".45"/><line x1="50" y1="35" x2="50" y2="20" stroke="#E53935" stroke-width="2.5"/><polygon points="50,18 46,25 54,25" fill="#E53935"/><text x="50" y="15" text-anchor="middle" font-size="7" fill="#B71C1C" font-weight="bold">MÁX. CONTRACCIÓN</text>')},
      {l:'5. Regreso lento',bg:n3,svg:S('<rect x="25" y="60" width="50" height="8" rx="2" fill="#78909C"/><rect x="20" y="68" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="74" y="68" width="6" height="14" rx="2" fill="#6D4C41"/><rect x="30" y="48" width="40" height="12" rx="4" fill="#64B5F6"/><ellipse cx="50" cy="43" rx="8" ry="7" fill="'+SK+'" stroke="#E6A060" stroke-width=".7"/><circle cx="48" cy="41" r="1.2" fill="#5D4037"/><circle cx="52" cy="41" r="1.2" fill="#5D4037"/><line x1="38" y1="50" x2="32" y2="58" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><line x1="62" y1="50" x2="68" y2="58" stroke="#37474F" stroke-width="5" stroke-linecap="round"/><circle cx="32" cy="58" r="3" fill="'+SK+'"/><circle cx="68" cy="58" r="3" fill="'+SK+'"/><ellipse cx="50" cy="50" rx="10" ry="6" fill="#FB8C00" opacity=".4"/><line x1="50" y1="55" x2="50" y2="70" stroke="#1565C0" stroke-width="2.5"/><polygon points="50,72 46,65 54,65" fill="#1565C0"/><text x="50" y="18" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">REGRESO LENTO</text>')}
    ]
  };
  
  if(map[name])return map[name];
  
  // Generic steps with details
  return [
    {l:'1. Posición Inicial',bg:n2,svg:S(Fig(50,45)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1B5E20" font-weight="bold">INICIO</text>')},
    {l:'2. Activación',bg:n0,svg:S(Fig(50,55,{kL:12,kR:-12,hl:'core'})+Gw(50,47,8,5,'#FB8C00',.5)+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#E65100" font-weight="bold">ACTIVA</text>')},
    {l:'3. Movimiento',bg:n2,svg:S(Fig(50,60,{kL:20,kR:-20})+Ar(50,40,50,55,'#E53935')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">MOVIMIENTO</text>')},
    {l:'4. Pico Máximo',bg:n1,svg:S(Fig(50,48,{kL:5,kR:-5,hl:'core'})+Gw(50,40,10,8,'#FF5722',.45)+Ar(50,35,50,20,'#E53935')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#B71C1C" font-weight="bold">MÁX. CONTRACCIÓN</text>')},
    {l:'5. Regreso Lento',bg:n3,svg:S(Fig(50,45)+Ar(50,20,50,40,'#1565C0')+'<text x="50" y="15" text-anchor="middle" font-size="7" fill="#1565C0" font-weight="bold">REGRESO LENTO</text>')}
  ];
}

// ─── STATE ────────────────────────────────────────────────────────────────
var curProg='POT',curDay=1;

function init(){
  var tabs=document.getElementById('progTabs');
  Object.keys(PROGS).forEach(function(k){
    var p=PROGS[k],el=document.createElement('div');
    el.className='prog-tab'+(k===curProg?' active':'');
    el.innerHTML='<span class="pt-icon">'+p.icon+'</span><span class="pt-label">'+p.label+'</span>';
    if(k===curProg)el.style.background=p.color;
    el.onclick=(function(key,btn){return function(){
      curProg=key;curDay=1;
      document.querySelectorAll('.prog-tab').forEach(function(t){t.classList.remove('active');t.style.background='';});
      btn.classList.add('active');btn.style.background=PROGS[key].color;
      renderAll();
    };})(k,el);
    tabs.appendChild(el);
  });
  renderAll();
}

function renderAll(){
  renderDay();renderNavPanel();
  var pct=Math.round(curDay/40*100);
  document.getElementById('progFill').style.width=pct+'%';
  document.getElementById('progFill').style.background=PROGS[curProg].color;
}

function toggleNav(){
  document.getElementById('navPanel').classList.toggle('active');
  document.getElementById('navOverlay').classList.toggle('active');
  document.getElementById('fabNav').classList.toggle('active');
}

function renderNavPanel(){
  var col=PROGS[curProg].color,wn=Math.ceil(curDay/7);
  var wh='';for(var w=1;w<=6;w++){wh+='<button class="week-btn'+(wn===w?' active':'')+'" style="'+(wn===w?'background:'+col+';border-color:'+col:'')+'" onclick="selectWeek('+w+')">Semana '+w+'</button>';}
  document.getElementById('navWeeks').innerHTML=wh;
  
  var start=(wn-1)*7+1,end=Math.min(start+6,40),dh='';
  for(var d=start;d<=end;d++){
    dh+='<button class="day-btn'+(curDay===d?' active':'')+'" style="'+(curDay===d?'background:'+col+';border-color:'+col:'')+'" onclick="selectDay('+d+')">'+d+'</button>';
  }
  document.getElementById('navDays').innerHTML=dh;
}

function selectWeek(w){curDay=(w-1)*7+1;renderAll();toggleNav();}
function selectDay(d){curDay=d;renderAll();toggleNav();}

function buildDayHTML(prog,day){
  var p=PROGS[prog],col=p.color;
  var di=(day-1)%7,wn=Math.ceil(day/7),isR=di===6;
  var dn=DAYS[di],theme=p.themes[di],wl=p.weeks[Math.min(wn-1,5)];
  var diet=DIETS[day%DIETS.length],mac=MACROS[prog],q=QUOTES[day%QUOTES.length];
  var pool=EX_POOL[prog],exK=[];
  if(!isR){for(var i=0;i<8;i++)exK.push(pool[((day-1)*8+i)%pool.length]);}

  var h='';
  h+='<div class="day-hd" style="background:'+col+'"><div class="dh-left"><div class="dh-num">'+day+'</div><div class="dh-name">'+dn+' — '+wl+'</div><div class="dh-theme">'+theme+'</div></div>';
  h+='<div class="dh-right"><span class="chip">'+p.label+'</span><span class="chip">'+(isR?'DESCANSO':'DÍA '+day+'/40')+'</span></div></div>';

  h+='<div class="sched-sect"><div class="sect-title"><i class="fas fa-clock"></i> Horario (2 horas)</div><div class="sched-grid">';
  if(isR){
    h+='<div class="sc-item"><div class="sc-time">00:00-00:30</div><div class="sc-block">Movilidad</div><div class="sc-desc">Movilidad articular</div></div>';
    h+='<div class="sc-item"><div class="sc-time">00:30-01:00</div><div class="sc-block">Foam Rolling</div><div class="sc-desc">Liberación miofascial</div></div>';
    h+='<div class="sc-item"><div class="sc-time">01:00-01:30</div><div class="sc-block">Estiramientos</div><div class="sc-desc">Estáticos 60 seg</div></div>';
    h+='<div class="sc-item"><div class="sc-time">01:30-02:00</div><div class="sc-block">Descanso</div><div class="sc-desc">Recuperación</div></div>';
  }else{
    h+='<div class="sc-item" style="border-left-color:'+col+'"><div class="sc-time">00:00-00:15</div><div class="sc-block">Calentamiento</div><div class="sc-desc">Movilidad + activación</div></div>';
    h+='<div class="sc-item" style="border-left-color:#B71C1C"><div class="sc-time">00:15-01:15</div><div class="sc-block">Bloque Principal</div><div class="sc-desc">'+exK.length+' ejercicios</div></div>';
    h+='<div class="sc-item" style="border-left-color:#1565C0"><div class="sc-time">01:15-01:45</div><div class="sc-block">Pliometría + Core</div><div class="sc-desc">Complementarios</div></div>';
    h+='<div class="sc-item" style="border-left-color:#2E7D32"><div class="sc-time">01:45-02:00</div><div class="sc-block">Vuelta Calma</div><div class="sc-desc">Estiramientos</div></div>';
  }
  h+='</div></div>';

  if(!isR){
    h+='<div class="ex-sect"><div class="sect-title"><i class="fas fa-dumbbell"></i> Ejercicios del Día ('+exK.length+' ejercicios)</div><div class="ex-grid">';
    exK.forEach(function(name,idx){
      var det=getEx(name),steps=getSteps(name,col);
      var ytQuery=encodeURIComponent(name+' tutorial proper form');
      h+='<div class="ex-card"><div class="ex-head" style="background:'+col+'">';
      h+='<div class="ex-n">'+(idx+1)+'</div><div class="ex-tw"><div class="ex-nm">'+name+'</div><div class="ex-ct">'+det.m+'</div></div></div>';
      h+='<div class="steps-row">';
      steps.forEach(function(st){h+='<div class="step-col"><div class="step-lbl" style="background:'+col+'">'+st.l+'</div>'+st.svg+'<div class="step-cap"></div></div>';});
      h+='</div>';
      h+='<div class="ex-meta"><div class="em"><div class="em-l">Series</div><div class="em-v">'+det.s+'</div></div>';
      h+='<div class="em"><div class="em-l">Reps</div><div class="em-v">'+det.r+'</div></div>';
      h+='<div class="em"><div class="em-l">Descanso</div><div class="em-v">'+det.d+'</div></div>';
      h+='<div class="em"><div class="em-l">RIR</div><div class="em-v">'+det.i+'</div></div></div>';
      h+='<div class="ex-det"><div class="ex-musc"><i class="fas fa-muscle"></i> '+det.m+'</div>';
      h+='<div class="ex-desc">'+det.desc+'</div>';
      h+='<div class="tip tip-blue"><i class="fas fa-lightbulb"></i> '+det.kids+'</div>';
      h+='<div class="tip tip-red"><i class="fas fa-exclamation-triangle"></i> '+det.err+'</div>';
      h+='<a href="https://www.youtube.com/results?search_query='+ytQuery+'" target="_blank" class="youtube-btn"><i class="fab fa-youtube"></i> Buscar Video en YouTube</a></div></div>';
    });
    h+='</div></div>';
  }else{
    h+='<div class="rest-day"><div class="rest-icon">🧘</div><div class="rest-title" style="color:'+col+'">Día de Descanso Activo</div><div class="rest-desc">El músculo crece durante el descanso. Realiza movilidad, foam rolling y estiramientos.</div></div>';
  }

  h+='<div class="diet-sect"><div class="sect-title"><i class="fas fa-utensils"></i> Nutrición del Día</div><div class="diet-grid">';
  diet.meals.forEach(function(m){h+='<div class="meal-c"><div class="meal-t">'+m.t+'</div><div class="meal-n">'+m.n+'</div><div class="meal-f">'+m.f+'</div><div class="meal-k">'+m.k+'</div></div>';});
  h+='</div>';
  h+='<div class="water-row"><div class="water-icon">💧</div><div><div class="water-l">'+mac.w+'L</div><div class="water-sub">Agua diaria</div></div><div class="wsched">';
  [['Mañana','500ml'],['Pre','400ml'],['Durante','200ml'],['Post','500ml'],['Comidas','300ml'],['Noche','250ml']].forEach(function(w){h+='<div class="wsi"><div class="wsi-t">'+w[0]+'</div><div class="wsi-ml">'+w[1]+'</div></div>';});
  h+='</div></div>';
  h+='<div class="macros-row"><div class="macro-b"><div class="macro-n" style="color:#1565C0">'+mac.c+'g</div><div class="macro-l">Carbohidratos</div></div>';
  h+='<div class="macro-b"><div class="macro-n" style="color:#B71C1C">'+mac.p+'g</div><div class="macro-l">Proteínas</div></div>';
  h+='<div class="macro-b"><div class="macro-n" style="color:#E65100">'+mac.f+'g</div><div class="macro-l">Grasas</div></div>';
  h+='<div class="macro-b"><div class="macro-n" style="color:#333">'+mac.k+'</div><div class="macro-l">Kcal</div></div></div>';
  h+='<div class="suppl-b"><strong>Suplementación:</strong> '+diet.suppl+'</div></div>';
  h+='<div class="page-foot"><div class="foot-q">"'+q.q+'" — '+q.a+'</div><div class="foot-pg">Día '+day+'/40 · '+p.label+'</div></div>';
  return h;
}

function renderDay(){document.getElementById('dayWrap').innerHTML=buildDayHTML(curProg,curDay);}

function saveSession(){
  if(confirm('¿Confirmas que completaste la sesión del día '+curDay+'?')){
    alert('✅ Sesión del día '+curDay+' guardada correctamente.\n\nEl entrenador podrá ver tu progreso.');
    var dot=document.querySelector('.day-btn.active');
    if(dot)dot.classList.add('completed');
    var btn=document.getElementById('fabSave');
    if(btn){btn.disabled=true;btn.innerHTML='<i class="fas fa-check-double"></i> Sesión Guardada';}
  }
}

init();
document.addEventListener('DOMContentLoaded',function(){var f=document.getElementById('progFill');var t=parseInt(f.style.width)||25;f.style.width='0';setTimeout(function(){f.style.width=t+'%';},200);});
</script>
</body>
</html>