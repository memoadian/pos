# Módulo Offline (POS híbrido)

## Objetivo

Que el POS pueda seguir cobrando cuando se cae el internet (catálogo, precios
y stock ya descargados en el navegador), y que esas ventas se sincronicen
solas con el servidor al recuperar la conexión, usando un diario durable e
idempotencia. No sustituye un respaldo externo del dispositivo.

## Contexto y decisiones tomadas

-   Catálogo: **400 productos** aprox. → se sincroniza **completo** en cada
    carga del POS (no hace falta delta por ahora, ~250 KB).
-   Prod corre en **HTTPS** (Cloudflare) → Service Worker viable.
-   Stock al sincronizar una venta offline: **se acepta y se marca**
    (`stock_issue`), nunca se rechaza. El stock puede quedar negativo; lo
    revisa un admin después.
-   La interfaz **bloquea productos sin stock y cantidades superiores al stock
    local**, también offline (decisión del usuario). El servidor puede recibir
    una existencia diferente al sincronizar y entonces marca `stock_issue`.
-   Cada intento queda ligado a **usuario, sucursal, caja y terminal originales**
    mediante un contexto autenticado y cifrado por el servidor.
-   Abrir y cerrar caja siguen requiriendo conexión.

## Arquitectura

Servidor sigue siendo la única fuente de verdad. El navegador guarda una
**copia de trabajo** (catálogo + ventas pendientes) en IndexedDB y la
reconcilia cuando hay red.

```
┌─────────────┐   catálogo completo    ┌──────────────┐
│   Servidor  │ ─────────────────────► │  IndexedDB   │
│  (MySQL)    │                        │  (navegador) │
│             │ ◄───────────────────── │              │
└─────────────┘   ventas de la outbox  └──────────────┘
```

-   `products` (store): catálogo legado, conservado sin borrar sus datos.
-   `outbox` (store): diario de intentos y recibos confirmados.
-   `meta` (store): catálogo separado por contexto, última actualización,
    contexto autorizado y marcas locales de cierre.

## Fases

### Fase 1 - Cimientos PWA

-   Service Worker manual (`public/sw.js`) que cachea el shell del POS y los
    assets de `public/build` (network-first con fallback a caché).
-   Quitar dependencias de CDN externo del layout (bootstrap-icons, fuente
    Inter) y auto-hospedarlas, porque sin red no cargan.
-   Indicador de conexión en el header del POS (heartbeat `GET /ping`).
-   `navigator.storage.persist()` al entrar al POS.

### Fase 2 - Catálogo local y búsqueda offline

-   `GET /pos/catalog`: devuelve todos los productos activos de la sucursal
    con precios/stock ya resueltos (mismo shape que `searchProducts`).
-   IndexedDB (`resources/js/pos/db.js`, `catalog.js`) con store `products`
    legado indexado por `barcode`; la versión actual guarda las instantáneas
    completas por contexto en `meta`.
-   Búsqueda **local-first siempre** (con o sin red): mismo código busca en
    IndexedDB por nombre/barcode/alias, replicando `Product::scopeSearch`.
    El servidor deja de resolver búsquedas letra por letra.
-   Refresco de catálogo al entrar al POS y cada 5 min si hay red.

### Fase 3 - Outbox y sincronización

-   Migración: `sales.sold_at`, `sales.offline_ref`, `sales.stock_issue`.
-   `StoreSaleRequest` + `SaleService::processSale`: modo `offline` que
    omite la validación de stock y marca `stock_issue` en vez de rechazar.
-   Cliente: **antes de enviar cualquier cobro**, la clave se guarda junto con
    el carrito y el intento completo se confirma en IndexedDB. Sin confirmación
    de almacenamiento no se envía ni se presenta el cobro como guardado.
    Si no hay red o se pierde la respuesta, se imprime el ticket provisional
    `OFF-XXXXXXXX` y se conserva la misma clave.
-   Sincronización FIFO de la outbox al reconectar (evento `online` +
    heartbeat + cada 30s si hay pendientes), reusando el
    `idempotency_key` que ya existe para no duplicar ventas.
-   Contador de pendientes y errores visible. El cierre revisa ambos, también
    entrando desde Mi Caja. Además el servidor bloquea cierre/eliminación
    mientras exista una terminal habilitada para offline sin conciliar.

### Fase 4 - Endurecimiento (futuro, no en este alcance)

-   Gastos y movimientos de caja offline (mismo patrón de outbox).
-   Alertas de ventas con `stock_issue` sin revisar o pendientes viejas.
-   Ajustar `SESSION_LIFETIME` para turnos largos de caja.

## Riesgos aceptados

-   Si el navegador borra sus datos con ventas pendientes, esas ventas se
    pierden (no hay forma de evitarlo del todo; se mitiga con el contador
    visible y sync agresivo al reconectar).
-   Precios/stock offline pueden estar desactualizados frente a cambios
    hechos en admin durante el corte; la venta se registra al precio
    mostrado en pantalla (mismo comportamiento que ya tiene el POS online).
-   Sobreventa mientras la caja está offline es inherente al modelo;
    por eso el servidor acepta y marca en vez de rechazar.

## Detalles de implementación

-   Stock negativo: `Inventory::decrement()` no dispara el guard de
    `saving` que impide negativos en updates normales (ese guard solo
    protege escrituras via `save()`/`update()`), asi que una venta offline
    puede dejar el stock en negativo sin tocar esa validacion. Un producto
    sin registro de `Inventory` en la sucursal (caso raro: sucursal creada
    despues del producto) se crea en 0 antes de descontar.
-   El catalogo (`GET /pos/catalog`) reusa el mismo mapeo de producto que
    `searchProducts`, ahora extraido a `PosController::mapProductsForPos()`.
-   IndexedDB (`pos_offline`, stores `products`/`outbox`/`meta`) vive en
    `resources/js/pos/{db,catalog,outbox,sync,connection}.js`, expuesto
    como `window.PosOffline` desde `resources/js/app.js`. El script inline
    de `pos/index.blade.php` lo consume porque los modulos de Vite
    (`@vite`, deferred) siempre terminan de ejecutarse antes de que dispare
    `DOMContentLoaded`.
-   bootstrap-icons se saco del CDN externo y se instalo como dependencia
    (`resources/css/app.css`), porque sin red no cargaba.

## Estado de implementación

-   [x] Fase 1 - Cimientos PWA
-   [x] Fase 2 - Catálogo local y búsqueda offline
-   [x] Fase 3 - Outbox y sincronización
-   [ ] Pendiente: gastos/movimientos offline, respaldo externo y alertas de antigüedad.

## Endurecimiento implementado (2026-12-04)

- **Contexto original:** `POST /pos/offline-context` registra una terminal en
  `pos_offline_devices`. La cola guarda el contexto firmado/cifrado devuelto.
  El checkout comprueba usuario autenticado, sucursal autorizada, caja original
  y terminal; no usa una caja nueva ni la sucursal actualmente seleccionada.
  Las colas antiguas sin contexto se conservan en error para conciliación
  manual, nunca se adoptan silenciosamente.
- **Persistencia y recuperación:** el carrito v3 incluye `orderKey`; el intento
  queda en IndexedDB antes del POST. Al recargar, un intento ya registrado no
  se restaura como un carrito nuevo. Los recibos `synced` se retienen en el
  diario local para recuperar confirmaciones cuya respuesta no llegó a la UI.
  Las escrituras esperan `transaction.oncomplete`.
- **Envío concurrente:** `public/pos-offline-runtime.js` comparte código entre
  pestaña y service worker. Cada registro tiene un bloqueo temporal adquirido
  atómicamente en IndexedDB; tras una interrupción se puede recuperar cuando
  vence (60 s). La cola se ordena por fecha, no por UUID. El servidor serializa
  cobros/cierres bloqueando la caja y comprueba de nuevo la clave idempotente
  dentro de la transacción. Un reintento ya confirmado puede reconocerse aunque
  la caja haya cerrado o el producto esté inactivo.
- **Errores:** red, respuestas inciertas, 5xx y 429 se mantienen pendientes;
  401/419 pausan hasta renovar sesión. Rechazos explícitos se conservan en
  error para revisión/reintento; en un cobro online rechazado antes de aceptarlo
  la UI conserva el carrito editable. No se borra una venta por un fallo de red.
- **Cierre conciliado:** la comprobación local de pendientes/errores y el
  bloqueo de nuevos intentos se hacen en una transacción IndexedDB. Después
  `POST /cash-register/offline-clearance` libera únicamente esa terminal.
  El servidor exige que todas las terminales registradas se hayan liberado.
  Esto es deliberadamente conservador: si otro equipo quedó desconectado,
  primero debe volver, sincronizar y confirmar el cierre. El servidor no puede
  inspeccionar por sí solo los datos de un navegador desconectado.
- **Segundo plano:** se registra el tag Background Sync `pos-outbox`.
  El worker obtiene identidad y CSRF vigentes desde `GET /pos/sync-session`;
  no envía registros de otro usuario ni evita la autenticación. Si el navegador
  lo permite, puede enviar sin la pestaña del POS. **No se garantiza con el
  navegador terminado, el equipo apagado, sesión expirada o permisos denegados.**
  Sin esa API, el POS debe permanecer abierto; se muestra aviso si hay pendientes.
- **Catálogo:** se separa por usuario/sucursal/caja y se comprueba que una
  respuesta pertenece al contexto esperado. El shell se renueva antes de
  dar por terminada la respuesta para no restaurar HTML obsoleto al recargar.

### Respaldo y recuperación

Se sigue solicitando almacenamiento persistente al navegador. Esto no impide
el borrado manual, fallos de disco o pérdida del equipo. **La exportación e
importación de un respaldo externo aún no están implementadas**: se recomienda
añadirlas con las mismas claves y contexto original, comprobación de integridad
y revisión administrativa de terminales perdidas. No se deben borrar datos ni
forzar la eliminación de una terminal para desbloquear un corte sin conciliar.

### Verificación

```bash
docker compose exec -T pos-app php artisan test --filter=PosOfflineCheckoutTest
pnpm test:js
pnpm run build
```

Las pruebas JS usan IndexedDB simulado (`fake-indexeddb`) y las del backend
SQLite en memoria. La aceptación en navegador se debe realizar con datos
aislados: venta offline, recarga, respuesta perdida tras confirmar en servidor,
reintento con la misma clave, cambio de usuario/sucursal y cierre con errores.
Background Sync necesita además un navegador que permita esa API.
