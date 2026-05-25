# La Guardia FC - Sistema de Gestión Deportiva

Sistema web para la gestión de jugadores, entrenamientos, dietas, evaluaciones y más del club La Guardia FC.

## Requisitos

- PHP 8.0+
- MySQL / MariaDB
- Servidor web (Apache, Nginx, o PHP built-in)

## Instalación

1. Clonar el repositorio:
```bash
git clone https://github.com/Denisdrac/laguardia-fc-completo.git
```

2. Copiar `config/config.example.php` a `config/config.php` y configurar los datos de conexión:
```bash
cp config/config.example.php config/config.php
```

3. Importar la base de datos:
```bash
mysql -u usuario -p < laguardia_fc.sql
```

4. Iniciar el servidor:
```bash
php -S localhost:8080
```

5. Abrir en el navegador: `http://localhost:8080`

## Usuarios por defecto

- **Admin**: admin@laguardia-fc.com / password
- **Jugadores**: creados desde el panel de administración
