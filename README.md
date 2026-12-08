# MP Calculadora de Cuotas (Modal) — v1.5.2

## Para qué sirve

Muestra en la ficha de producto de WooCommerce un botón que abre una ventana (en el celular, un panel que sube desde abajo) donde el cliente ve **cómo puede pagar**: las cuotas reales de Mercado Pago y otros métodos de pago que configures vos (transferencia, efectivo, cuotas propias…), cada uno con su descuento o recargo. El cliente solo elige, **sin escribir ningún dato de su tarjeta**. Conoce el costo antes de llegar al checkout.

- **Autor:** Liser Developer — [liser.net](https://liser.net/)
- **Licencia:** GPL-2.0-or-later
- **Uso de IA:** desarrollado con asistencia de inteligencia artificial (Claude, de Anthropic) y revisado por el autor.
- **Aviso:** proyecto independiente, no afiliado ni avalado por Mercado Pago. "Mercado Pago" es marca de sus titulares.

## Estructura

```
mp-installments-modal/
├── mp-installments-modal.php      ← principal: cabecera, valores por defecto, migración, carga
├── includes/
│   ├── credentials.php            ← Access Token (plugin oficial o manual)
│   ├── gateways.php               ← lectura (solo lectura) de los métodos de pago activos de WooCommerce
│   ├── admin-settings.php         ← ajustes con Settings API (WooCommerce > MP Calculadora de Cuotas)
│   └── frontend-modal.php         ← botón, shortcode, modal y consultas a Mercado Pago
├── assets/
│   ├── css/mp-modal.css  · js/mp-modal.js     ← modal (frontend)
│   └── css/mp-admin.css  · js/mp-admin.js     ← panel de administración
├── readme.txt
└── README.md
```

## Instalación

1. Subí el `.zip` en **Plugins > Añadir nuevo > Subir plugin** y activalo (o copiá la carpeta a `wp-content/plugins/`).
2. Entrá a **WooCommerce > MP Calculadora de Cuotas** y configurá.

## Configuración

El panel (WooCommerce > MP Calculadora de Cuotas) tiene cuatro pestañas: **Mercado Pago**, **Canales de venta**, **Métodos de pago** y **Apariencia**. Hay un único botón *Guardar cambios* que guarda todas, y al final de la página está el cuadro *Acerca de este plugin*.

### 1. Integración con Mercado Pago (se activa y desactiva)

- **Activada** (por defecto): el modal consulta a Mercado Pago las tarjetas, bancos y cuotas reales. **Esas cuotas no se configuran a mano**: se leen de tu cuenta tal cual están.
  - Credenciales: del plugin oficial de Mercado Pago (respeta su modo TEST/Producción) o un Access Token propio. El botón **Probar conexión** valida el token y la consulta de cuotas.
- **Desactivada**: el plugin sigue funcionando, pero con las cuotas que configures manualmente.

### 2. Canales de venta (opcional)

Para tiendas que venden por más de un canal (por ejemplo **online** y **sucursal** con posnet, con otros intereses). Activá *"Preguntar primero dónde se realiza la compra"* y el modal pregunta el canal antes de mostrar los métodos de pago. Vienen dos canales de ejemplo (Online y Sucursal); podés renombrarlos, cambiar descripción, ícono y etiqueta destacada, agregar hasta 6 o eliminarlos.

En cada método de pago (pestaña **Métodos de pago**) elegís **"Se muestra en: todos los canales / solo en algunos"**. Para tener cuotas distintas por canal, creá un método propio por canal (ej. "Tarjeta en sucursal", con sus cuotas, solo en Sucursal) y dejá Mercado Pago solo en Online. Los métodos de la tienda nuevos aparecen en todos los canales. Si un canal queda sin métodos no se ofrece, y si queda uno solo no se pregunta nada. Desactivada, el modal funciona como siempre.

### 3. Métodos de pago del modal

El panel lista, en este orden:

1. **Mercado Pago** (siempre primero; viene activo y solo se puede ocultar).
2. **Los métodos de pago que ya están activos en tu tienda** (WooCommerce > Ajustes > Pagos: transferencia, efectivo, etc.). **Aparecen solos, no hace falta crearlos.** Cada uno tiene su interruptor *Mostrar en el modal* para ocultarlo. Los métodos que Mercado Pago instala en WooCommerce no se repiten (ya está el de Mercado Pago).
3. **Métodos propios** que agregues con "+ Agregar método de pago" (por si querés mostrar algo que no está en la tienda) y que podés eliminar.

> **El plugin solo lee los métodos de pago de la tienda.** No los crea, modifica, activa ni desactiva, y no toca el checkout ni los pedidos. Todo lo que configures acá (interruptores, nombres, descuentos, recargos, cuotas) vive en los ajustes de este plugin y afecta únicamente al modal.
>
> - Si un método se **desactiva en WooCommerce**, deja de verse en el modal automáticamente y en el panel aparece marcado como "No activo en la tienda" (se conserva su configuración por si lo reactivás; podés quitarla).
> - Si un método de la tienda tiene el **nombre vacío**, el modal usa el título que le puso WooCommerce. Podés escribir otro solo para el modal.
> - Los métodos nuevos de la tienda que detecte el plugin (por ejemplo, tras activar uno en WooCommerce) aparecen activos, como *un solo pago*, hasta que los edites.

Cada método tiene:

| Campo | Qué hace |
|---|---|
| **Mostrar en el modal** | Activa o desactiva el método. |
| **Nombre y descripción** | Lo que ve el cliente. Editables. |
| **Descuento o recargo** | Porcentaje (ej: 10% de descuento por transferencia). **Solo se muestra en el modal; no cambia el carrito ni el pedido.** |
| **Tipo de pago** | *Un solo pago*: muestra el precio y, si hay, el descuento/recargo y el total. *En cuotas*: tabla editable. |
| **Cuotas** | Botón "+ Agregar cuotas": cantidad de cuotas e **interés total %** (0 = sin interés). Se pueden quitar. |

Con Mercado Pago activo, su tarjeta solo permite editar nombre, descripción y descuento/recargo; el tipo de pago y las cuotas se ocultan porque vienen de Mercado Pago. Si Mercado Pago deja de responder, el modal usa de respaldo las cuotas manuales de ese método (si cargaste alguna).

> Interés total: 12 cuotas con 35% sobre $100.000 → total $135.000 → 12 cuotas de $11.250.
> El descuento/recargo se aplica **al precio antes de calcular las cuotas**.

### 4. Textos y apariencia

Posición del botón (debajo del precio, antes/después del carrito o solo shortcode `[liser_mpim_button]`), textos, la pregunta "¿Cómo te gustaría realizar el pago?", promociones (una por línea) colores y estilo del botón (padding, margen, tamaño del texto, negrita y subrayado).

## Cómo se ve el modal

Si activaste canales de venta, primero aparece la pantalla *"¿Dónde querés realizar la compra?"*; con **‹ Volver** se retrocede paso a paso (cuotas → métodos → canales).

Diseño en dos pantallas (v1.4), con botón rojo de cierre y, en el celular, panel que sube desde abajo.

1. **Más de un método activo:** pantalla *"¿Cómo te gustaría realizar el pago?"* con los métodos en tarjetas de dos columnas: ícono, nombre, descripción y chip de descuento/recargo. Si a un método le definís una **Etiqueta destacada** (ej. "La mejor opción") aparece como cinta naranja sobre su tarjeta.
2. **Detalle del método:** barra superior con **‹ Volver** y el método elegido, tarjeta de oferta (precio final, precio original tachado y chip "10% OFF"), la **mejor cuota sin interés** destacada y el resto bajo **"Otras cuotas"** (`3x $ …`, total y CFT/interés).
3. **Un solo método activo:** no se pregunta nada; se muestra directamente el detalle.
4. **Mercado Pago:** primero las **tarjetas**, luego los **bancos** y recién después de elegir banco se muestran las **cuotas**. Con una tarjeta de **débito** se muestra pago único. Si una tarjeta tiene un solo banco, se elige solo.
5. **Un solo pago / cuotas manuales:** oferta con descuento o recargo, o lista de cuotas con total e interés.

Cada método tiene un **Ícono** (automático por defecto) y una **Etiqueta destacada** opcional (hasta 24 caracteres), configurables en Ajustes > Métodos de pago.

Si ningún método está activo, el botón no se muestra.

## Cómo verificar que funciona

1. **Probar conexión** (pestaña **Mercado Pago**): debe decir "Conexión correcta… consulta de cuotas funcionando". Si dice que no devolvió datos, desactivá la integración y usá cuotas manuales.
2. Abrí un producto con precio: debe verse el botón. Click: el modal abre; se cierra con **Esc**, clic fuera o la **X**.
3. Abrí el panel: tus métodos activos de WooCommerce (ej. transferencia, efectivo) ya deben estar listados. Ponele 10% de descuento a uno: en el modal debe aparecer con el chip y, al elegirlo, el precio, el descuento y el total. Apagá su interruptor: desaparece del modal. Desactivalo en WooCommerce: también desaparece (el checkout no cambia por nada de lo que hagas acá).
4. Elegí Mercado Pago > una tarjeta > un banco: recién ahí aparecen las cuotas.
5. Desactivá la integración y recargá: Mercado Pago pasa a usar tus cuotas manuales.
6. **Producto variable:** cambiá la variación y reabrí el modal: el precio y los cálculos se actualizan.
7. **Móvil** (≤ 640 px): el modal sube desde abajo y se cierra deslizando la cabecera hacia abajo.

## Rendimiento

- Los assets se sirven minificados (`*.min.js` / `*.min.css`); con `SCRIPT_DEBUG` activo se usan los originales. Tras editar `assets/js/mp-modal.js` o `assets/css/mp-modal.css`, ejecutá `bin/build-min.sh` para regenerarlos.
- El CSS se carga en el `<head>` de la ficha de producto; el JS va con `defer` y solo se carga si hay un botón.
- El panel de ajustes solo se carga en el administrador; las credenciales de Mercado Pago solo se leen si hace falta.
- Respuestas de la API cacheadas (tarjetas 12 h, cuotas 15 min) con límite de consultas por IP; el navegador además memoriza lo ya consultado.

## Seguridad (resumen de la revisión)

- **Permisos y CSRF:** el panel exige `manage_woocommerce` (menú y guardado) y usa la Settings API (nonce). "Probar conexión" valida nonce y permiso.
- **Access Token:** solo del lado del servidor; nunca se imprime ni se envía al navegador. No se muestra en el formulario, se puede borrar con una casilla y se elimina al desinstalar el plugin. Se guarda en la base como cualquier ajuste de WordPress (no cifrado).
- **Endpoints públicos (solo lectura):** entradas validadas, respuestas cacheadas y límite por IP (30/min) y global (150/min) para no agotar la cuota de la API. Detrás de un proxy/CDN, usá el filtro `mpim_client_ip`.
- **Salida:** todo se escapa en PHP (`esc_*`) y el JS usa `textContent`; los íconos SVG salen de una lista fija. Los logos solo se aceptan por HTTPS desde dominios de Mercado Pago/Libre (filtro `mpim_allowed_thumb_hosts`).
- **Solo lectura sobre WooCommerce:** no modifica métodos de pago, carrito, checkout ni pedidos.

## Prefijo para evitar conflictos

Todo lo que el plugin agrega al HTML lleva el prefijo `liser-mpim-`: clases y ids (`.liser-mpim-modal`, `#liser-mpim-overlay`), variables CSS (`--liser-mpim-primary`), handles de scripts y estilos, variables JS (`liserMpimData`) y acciones AJAX (`liser_mpim_installments`, `liser_mpim_payment_methods`). Para personalizar el estilo, apuntá a esas clases. Internamente se mantienen los nombres PHP (`MPIM_*`, `mpim_*`), y la opción `mpim_settings`. El shortcode es `[liser_mpim_button]`.

## Notas técnicas y de seguridad

- **No se pide ningún dato de la tarjeta.** No hay campos de texto ni SDK en el navegador: el cliente solo elige.
- **El Access Token nunca llega al navegador.** Las consultas (`/v1/payment_methods` y `/v1/payment_methods/installments`) las hace el servidor. Se cachean (tarjetas 12 h; cuotas 15 min por tarjeta y monto) y hay un límite de 30 consultas nuevas por minuto por IP.
- **Alcance de los valores de Mercado Pago:** se consultan por marca de tarjeta; los bancos disponibles y los costos salen de la respuesta de Mercado Pago. El costo final se confirma al pagar.
- **Promociones bancarias:** la API no devuelve un catálogo de promociones por banco; se cargan a mano.
- **Credenciales del plugin oficial:** se leen de `_mp_access_token_prod`, `_mp_access_token_test` y `checkbox_checkout_test_mode`. Si tu versión usa otros nombres, el panel mostrará "no encontrado"; ajustalos con el filtro `mpim_official_option_names` o ingresá el token a mano.
- **Actualización desde la 1.1:** la configuración se migra sola. El modo *estático* pasa a "integración desactivada" con tus cuotas dentro del método Mercado Pago; el *dinámico* queda con la integración activa. Se guarda al apretar "Guardar cambios".
- **Rendimiento:** la lista de tarjetas se incrusta en la página (si está en caché) o se precarga al pasar el mouse por el botón; render diferido, selector construido una sola vez, respuestas memorizadas, sin `backdrop-filter`.
- **Caché de métodos de la tienda:** la lista de métodos activos se guarda 1 hora (transient `mpim_gateways`) y se renueva sola cuando cambiás ajustes de pagos o (des)activás un plugin; el panel siempre muestra la lista actualizada. Para excluir un método de la detección: filtro `mpim_exclude_gateway`.
- Compatible con HPOS. Requiere WordPress 5.8+, PHP 7.4+ y WooCommerce 6.0+.
