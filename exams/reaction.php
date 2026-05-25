<?php
require_once '../config/config.php';
if (!isLoggedIn()) redirect('../login.php');
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <title>Examen de Reacción</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .reaction-box { width: 100%; height: 400px; display: flex; align-items: center; justify-content: center; font-size: 2rem; cursor: pointer; border-radius: 15px; user-select: none; }
        .waiting { background: #e74c3c; color: white; }
        .ready { background: #2ecc71; color: white; }
        .result-box { text-align: center; padding: 2rem; }
    </style>
</head>
<body>
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h3 class="mb-0"><i class="fas fa-bolt me-2"></i>Test de Tiempo de Reacción</h3>
                    </div>
                    <div class="card-body">
                        <div id="startScreen" class="text-center py-5">
                            <h4>Instrucciones:</h4>
                            <p class="lead">Cuando la caja cambie de <strong>ROJO</strong> a <strong>VERDE</strong>, haz clic lo más rápido posible.</p>
                            <button class="btn btn-primary btn-lg" onclick="startTest()">
                                <i class="fas fa-play me-2"></i>Comenzar Test
                            </button>
                        </div>
                        
                        <div id="testArea" class="d-none">
                            <div id="reactionBox" class="reaction-box waiting">
                                Espera...
                            </div>
                            <p class="text-center mt-3 text-muted">Intento <span id="attempt">1</span> de 5</p>
                        </div>
                        
                        <div id="results" class="result-box d-none">
                            <h3>Resultados</h3>
                            <div class="row mt-4">
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h5>Promedio</h5>
                                            <h2 class="text-primary" id="avgTime">0</h2>
                                            <small>ms</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h5>Mejor</h5>
                                            <h2 class="text-success" id="bestTime">0</h2>
                                            <small>ms</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h5>Peor</h5>
                                            <h2 class="text-danger" id="worstTime">0</h2>
                                            <small>ms</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button class="btn btn-primary mt-4" onclick="saveResults()">
                                <i class="fas fa-save me-2"></i>Guardar Resultados
                            </button>
                            <a href="../player/dashboard.php" class="btn btn-outline-secondary mt-4">Volver</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let attempts = 0;
        let reactionTimes = [];
        let startTime;
        let timeout;
        let isWaiting = false;
        let isReady = false;

        function startTest() {
            document.getElementById('startScreen').classList.add('d-none');
            document.getElementById('testArea').classList.remove('d-none');
            attempts = 0;
            reactionTimes = [];
            nextAttempt();
        }

        function nextAttempt() {
            if (attempts >= 5) {
                showResults();
                return;
            }
            
            attempts++;
            document.getElementById('attempt').textContent = attempts;
            const box = document.getElementById('reactionBox');
            box.className = 'reaction-box waiting';
            box.textContent = 'Espera...';
            isWaiting = true;
            isReady = false;
            
            const delay = 2000 + Math.random() * 3000;
            timeout = setTimeout(() => {
                box.className = 'reaction-box ready';
                box.textContent = '¡CLICK!';
                isWaiting = false;
                isReady = true;
                startTime = Date.now();
            }, delay);
        }

        document.getElementById('reactionBox').addEventListener('click', function() {
            if (isWaiting) {
                clearTimeout(timeout);
                alert('¡Muy pronto! Espera a que cambie a verde.');
                nextAttempt();
            } else if (isReady) {
                const reactionTime = Date.now() - startTime;
                reactionTimes.push(reactionTime);
                isReady = false;
                setTimeout(nextAttempt, 1000);
            }
        });

        function showResults() {
            document.getElementById('testArea').classList.add('d-none');
            document.getElementById('results').classList.remove('d-none');
            
            const avg = reactionTimes.reduce((a, b) => a + b, 0) / reactionTimes.length;
            const best = Math.min(...reactionTimes);
            const worst = Math.max(...reactionTimes);
            
            document.getElementById('avgTime').textContent = Math.round(avg);
            document.getElementById('bestTime').textContent = best;
            document.getElementById('worstTime').textContent = worst;
        }

        function saveResults() {
            const avg = reactionTimes.reduce((a, b) => a + b, 0) / reactionTimes.length;
            const best = Math.min(...reactionTimes);
            
            fetch('../api/save-exam.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    tipo: 'reaccion',
                    puntaje: Math.round(avg),
                    tiempo_reaccion: Math.round(best),
                    precision: 100
                })
            }).then(() => {
                alert('Resultados guardados');
                window.location.href = '../player/dashboard.php';
            });
        }
    </script>
</body>
</html>