# MEDISOFT — Sistema de Gestión de Consultorio Médico (DS2)

Aplicación web académica desarrollada en **Laravel 13** para gestionar los procesos administrativos, clínicos, financieros, de trámites EPS, informes y auditoría de un consultorio médico (**63 requisitos funcionales — RF-001 a RF-063**).

> **Alcance académico:** MEDISOFT utiliza únicamente datos ficticios y simplificaciones académicas documentadas (notificaciones de citas simuladas en `RF-061`, cuota moderadora parametrizada mediante `VALOR_CUOTA_DEMO` en `RF-038` y radicación simulada de trámites EPS en `RF-045`). No realiza integraciones reales con EPS, pasarelas de pago ni HL7/FHIR.

---

## Requisitos del entorno

- **PHP** `>= 8.3` (con extensiones `pdo_mysql`, `pdo_sqlite`, `mbstring`, `xml`, `gd`/`dom`, `fileinfo`)
- **Composer** `2.x`
- **Node.js** `>= 20.19` o `>= 22.12` (requerido por **Vite 8**) y `npm`
- **MySQL 8.0+** (recomendado para ejecución local) o **SQLite** (usado por defecto en pruebas automatizadas)

---

## Instalación rápida

```bash
# 1. Instalar dependencias PHP y frontend (usar Node 20.19+ / 22+)
composer install
npm ci
npm run build

# 2. Preparar archivo de entorno
cp .env.example .env
php artisan key:generate
```

Configura en `.env`:
- Conexión de base de datos (`DB_CONNECTION`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
- `VALOR_CUOTA_DEMO=4500` (importe académico de cuota moderadora para `RF-038`; usar `0` para demostrar cuota `EXENTA`).
- Para probar recuperación de contraseña (`RF-003`) sin servidor SMTP real, usa `MAIL_MAILER=log` y revisa el enlace en `storage/logs/laravel.log`.

---

## Inicialización de base de datos

### Opción A — Entorno listo para demostración académica (datos ficticios)

Ejecuta migraciones, carga los 60 permisos, los 3 roles base, el catálogo DIVIPOLA, cuentas de prueba, disponibilidad médica, EPS, pacientes y remisiones vigentes:

```bash
php artisan migrate:fresh
php artisan db:seed --class=DemoMedisoftSeeder
```

#### Cuentas ficticias de demostración

Todas las cuentas demo comparten la contraseña **`MedisoftDemo2026*`** (se puede iniciar sesión por correo o número de documento):

| Rol | Correo | Documento | Estado | Uso en demostración |
|---|---|---|---|---|
| **Administrador** | `admin.demo@medisoft.local` | `1000000001` | Activo | Usuarios, roles (`RF-054`/`RF-055`), informes, auditoría (`RF-063`) |
| **Médico** | `medico.demo@medisoft.local` | `1000000002` | Activo | Perfil médico (`RM-DEMO-101`), disponibilidad, atención clínica, historia |
| **Administrativo** | `adminis.demo@medisoft.local` | `1000000003` | Activo | Pacientes, EPS, remisiones, citas, pagos, recaudos, trámites, informes |
| **Administrativo** | `inactivo.demo@medisoft.local` | `1000000004` | **Inactivo** | Verificación de bloqueo de cuenta inactiva (`RF-007.1`) |

Pacientes ficticios incluidos:
- **Laura Gómez Demo** (`CC 2000000001`, `PARTICULAR`, activo) — flujo particular completo.
- **Carlos Pérez Demo** (`CC 2000000002`, `EPS`, activo) — incluye 2 remisiones vigentes (`REM-DEMO-001`, `REM-DEMO-002`) con `EPS Salud Demo S.A.`.
- **Sofía Inactiva Demo** (`CC 2000000003`, `INACTIVO`) — verificación de restricción de agenda (`RF-012.1`).

### Opción B — Instalación limpia (sin datos de demostración)

```bash
php artisan migrate --seed
php artisan divipola:import
```

`DatabaseSeeder` crea los 3 roles base (`Administrador`, `Médico`, `Administrativo`) y los 60 permisos funcionales (`RF-004` a `RF-063`). Para promover la primera cuenta interna existente a administrador:

```bash
php artisan medisoft:bootstrap-admin correo@ejemplo.local
```

---

## Levantar el servidor local

```bash
php artisan serve
```

Abre `http://127.0.0.1:8000/login` en el navegador.

---

## Módulos implementados (Sprints 1 a 5)

1. **Seguridad y usuarios internos (`RF-001`–`RF-007`, `RF-054`, `RF-055`):** inicio/cierre de sesión con correo o documento, recuperación de contraseña con enlace de un solo uso, gestión de usuarios internos y perfil médico independiente, administración de roles y asignación de permisos, sin autorregistro público ni autoeliminación de cuenta.
2. **Pacientes, catálogo EPS y remisiones (`RF-008`–`RF-023`, `RF-058`):** alta/edición/consulta/listado/inactivación con catálogo geográfico DIVIPOLA, historia clínica inicial, antecedentes clínicos y ciclo de vida de remisiones EPS.
3. **Agenda médica, notificaciones y atención clínica (`RF-024`–`RF-032`, `RF-056`, `RF-057`, `RF-059`, `RF-060`, `RF-061`):** disponibilidad por bloques, citas particulares y EPS, reprogramación y cancelación con liberación de cupo/remisión, agenda diaria, notificaciones simuladas con evidencia, inicio/registro/cierre de atención, tratamientos, fórmulas médicas e historia clínica unificada.
4. **Pagos particulares, cuota moderadora y trámites EPS (`RF-014`, `RF-033`–`RF-046`):** liquidaciones, pagos, recaudos, comprobantes, anulaciones preservando historial sin doble conteo, soportes privados, radicación simulada y seguimiento de estados.
5. **Consultas EPS, informes, exportación y auditoría (`RF-047`–`RF-053`, `RF-062`, `RF-063`):** consulta y listado de trámites, cinco informes operativos/financieros, exportación en **CSV** y **PDF**, y consulta filtrable de auditoría automática.

---

## Pruebas y calidad

```bash
# Ejecutar la suite completa (SQLite en memoria)
php artisan test --compact

# Formateo de código PHP con Laravel Pint
vendor/bin/pint --dirty

# Auditoría de dependencias
composer audit
npm audit --package-lock-only
```
