# Panel Financiero — PHP nativo + Tailwind CDN + JS Vanilla

Dashboard para pequeños negocios de **remodelación, construcción y limpieza**
(mercado EE. UU., montos en dólares USD, interfaz en español).

## Roles de usuario

| Rol | Qué ve |
|-----|--------|
| **Dueño** (`dueno`) | Modo Resumen (semáforo, ingresos/gastos/utilidad) y una **lista básica** de sus movimientos, sin alertas ni análisis. |
| **Superadmin** (`superadmin`) | Todo lo anterior, más el **Detalle de auditoría** (gastos atípicos, margen, filtros) y el módulo **Auditoría y capacitación**: KPIs y hallazgos (peligros, alertas y buenas prácticas) para exponerle al dueño sus falencias, con recomendaciones accionables. |

## Acceso

El login usa **nombre de usuario** (no correo): `usuario` + `contraseña`.

Las cuentas iniciales se definen en `config.php` → `USUARIOS_INICIALES` y solo
se crean en la primera visita a `login.php`, y **únicamente si la tabla
`usuarios` está vacía**. Si dejas el array en `[]`, no se crea ninguna cuenta
y las das de alta desde **Configuración → Usuarios y accesos** (solo superadmin).

| Usuario | Rol | Qué ve |
|---------|-----|--------|
| el que definas con `rol => 'dueno'` | Dueño | Resumen y movimientos |
| el que definas con `rol => 'superadmin'` | Superadmin | Todo + Auditoría + gestión de usuarios |

> Las contraseñas nunca se guardan en claro: solo el hash bcrypt en la BD.
> El desarrollador tiene acceso al código y a la base de datos por fuera de la
> aplicación; el superadmin es un usuario con perfil de administración y
> finanzas, sin acceso técnico.

## Estructura de archivos

```
dashboard/
├── login.php                  # Inicio de sesión por nombre de usuario (crea USUARIOS_INICIALES la 1ª vez)
├── logout.php                 # Cierra sesión
├── index.php                  # Dashboard (Resumen + Movimientos/Detalle según rol)
├── modulo.php                 # Router de módulos del menú lateral
├── db.php                     # Conexión PDO + moneda (USD)
├── includes/
│   ├── auth.php               # Sesión, roles y guardas de acceso
│   ├── functions.php          # Lógica de negocio + analizarNegocio() del superadmin
│   ├── sidebar.php            # Menú lateral (Auditoría solo para superadmin)
│   └── modulos/
│       ├── facturas.php       # Facturación (número auto, edición, clientes del directorio)
│       ├── planilla.php       # Colaboradores
│       ├── clientes.php       # Clientes / Proveedores (con edición)
│       ├── reportes.php       # Gráficas (Chart.js) y botones de exportación
│       ├── reportes_datos.php # Datos compartidos de Reportes para exportar
│       ├── reportes_excel.php # Generador .xlsx (OOXML + ZipArchive, sin librerías)
│       └── PdfReporte.php     # Generador PDF vectorial (sin librerías)
│       ├── auditoria.php      # SOLO superadmin: KPIs + hallazgos
│       └── configuracion.php  # Datos del negocio y tema
├── api/
│   ├── add_transaction.php    # AJAX: crear/editar/eliminar movimientos
│   ├── get_resumen.php        # AJAX: refresca el Resumen
│   ├── facturas.php           # CRUD de facturas (POST normal)
│   ├── clientes.php           # CRUD de contactos
│   ├── planilla.php           # CRUD de colaboradores
│   ├── configuracion.php      # Guarda configuración
│   └── exportar_reporte.php   # Descarga del reporte en Excel (.xlsx) o PDF
├── assets/
│   ├── css/styles.css         # Sistema de diseño (tokens, login, hallazgos)
│   └── js/                    # main.js, modulos.js
├── sql/
│   ├── schema.sql             # BD completa, para instalar desde cero
│   └── migracion_v2.sql       # Migración para instalaciones anteriores
└── README.md
```

## Base de datos (DreamHost)

Todas las credenciales viven en **un solo archivo**: `dashboard/config.php`
(`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`). `db.php` lo lee y el
resto del código entra por `conectarDB()` — no existe ninguna otra conexión
(MySQLi, `.env`, etc.) en el proyecto.

- `config.php` está en `.gitignore` **y** el `.htaccess` bloquea su lectura por
  HTTP: sus credenciales no se suben a Git ni se sirven en el navegador.
- `config.php` detecta el entorno: en `localhost`/CLI usa MySQL local (base
  `doublej`) y en cualquier otro host usa DreamHost
  (`mysql.doublejsolutions.com:3306`, base `doublej`). `config.example.php` es
  solo la plantilla con valores genéricos para otro despliegue.
- Esquema: las 11 tablas ya están creadas en `doublej`. Los archivos `sql/`
  se conservan para reinstalar o migrar desde phpMyAdmin / consola SQL; su
  carpeta tiene `.htaccess` que prohíbe servirlos por HTTP. No contienen
  credenciales: estas solo viven en `config.php`.
- Al primer acceso el sistema aplica una migración suave: crea la tabla
  `usuarios`, renombra `usuarios.email` → `usuarios.usuario` en instalaciones
  anteriores, elimina los usuarios de ejemplo y da de alta
  `USUARIOS_INICIALES` si no hay cuentas.

## Cuentas iniciales

Se definen en `config.php` → `USUARIOS_INICIALES` y solo se crean si la tabla
`usuarios` está vacía:

- Dueño: `jsalazar` / `admin123`
- Superadmin: `jdelgado` / `dev123`

> Cámbialas desde **Configuración → Mi cuenta** después del primer inicio.

## Módulos

- **Dashboard**: semáforo del negocio (margen ≥20% verde, ≥5% amarillo,
  menos de eso rojo) + registro rápido de movimientos.
- **Movimientos / Detalle**: el dueño ve su lista simple; el superadmin ve
  la tabla de auditoría con gastos atípicos (>1.5× el promedio), margen y
  filtros. Ambos pueden editar y eliminar movimientos.
- **Facturas**: número autogenerado (`F-0005`…), autocompletado de clientes
  desde el directorio (queda vinculada a la ficha), edición, validación de
  número duplicado y fechas, y **al marcar "pagada" crea el ingreso
  automáticamente** (y lo elimina si se desmarca o se borra la factura).
- **Clientes / Proveedores**: crear, editar y eliminar; total facturado por
  cliente; gastos periódicos con suma mensual equivalente.
- **Planilla**: colaboradores por hora, quincena o mes. Los pagos del mes se
  materializan como gastos **Nómina** y entran a Reportes / dashboard /
  Gastos (desglose mensual · quincenal · por hora).
- **Reportes**: ingresos vs gastos, pastel por categoría, utilidad mensual,
  filtro por cliente (proyecto activo) y detalle de planilla por frecuencia.
  Incluye botones **Excel (.xlsx)** y **PDF** que respetan el mes y el cliente
  seleccionados: el Excel trae 3 hojas editables (Resumen, Por cliente, Nómina)
  y el PDF es un documento vectorial listo para imprimir o compartir.
- **Auditoría y capacitación** (superadmin): KPIs (margen, cartera por
  cobrar, ticket promedio, personal/ingresos, días sin registrar…) y una
  lista de hallazgos ordenada por severidad con recomendación para cada uno,
  más una guía de cómo conducir la capacitación con el dueño.
- **Configuración**: nombre del negocio, datos de contacto y tema.

## Notas de diseño / decisiones

- **Moneda**: USD (`const MONEDA` en `config.php`).
- **Categorías** alineadas al rubro: ingresos de Remodelación / Construcción /
  Limpieza; gastos de Materiales, Nómina, Contratistas, Transporte, Seguros y
  permisos, Servicios públicos, Marketing y Otros gastos (se ajustan en
  `includes/functions.php`, `categoriasDisponibles()`).
- **Seguridad**: contraseñas con `password_hash` (bcrypt), sesión con cookie
  `HttpOnly` + `SameSite=Lax`, regeneración de id al entrar, consultas
  preparadas (PDO) en todo, y guardas de rol en páginas y endpoints.
- **Migración suave**: `asegurarEsquemaAuth()` crea la tabla `usuarios`,
  agrega las columnas nuevas de `facturas` / `transacciones` (incl. origen
  planilla), renombra `usuarios.email` → `usuarios.usuario` en instalaciones
  anteriores, elimina los usuarios de ejemplo de versiones previas y siembra
  los usuarios de `USUARIOS_INICIALES` si la tabla está vacía, sin pasos
  manuales.

## Próximos pasos sugeridos

- Tokens CSRF en todos los formularios.
- Multi-negocio (SaaS): tabla `negocios` + `negocio_id` en todas las tablas.
- Usuarios adicionales por negocio (contador, gerente) con permisos propios.
- Exportar el detalle de movimientos a Excel/PDF (los reportes ya se exportan).
- Recordatorios de cobro para facturas por vencer.
- Enviar facturas por correo electrónico.
