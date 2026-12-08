=== MP Calculadora de Cuotas (Modal) ===
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Tags: woocommerce, mercado pago, cuotas, installments, modal

Botón y modal en la ficha de producto de WooCommerce para mostrar cómo se puede pagar: cuotas reales de Mercado Pago y métodos propios con descuento o recargo, sin pedir datos de la tarjeta.

== Description ==

**¿Para qué sirve?**
Muestra en la página de producto un botón que abre una ventana (modal) donde el cliente ve cómo puede pagar: en cuántas cuotas, con qué interés, con qué descuento o recargo y qué promociones hay, antes de agregar el producto al carrito. Usa el precio del producto y, en productos variables, el de la variación elegida.

**No pide datos de la tarjeta.** El cliente solo elige.

Características:

* Integración con Mercado Pago que se activa y desactiva: con ella activa, el modal muestra tarjetas, bancos y cuotas reales (sin configurarlas a mano).
* Muestra automáticamente los métodos de pago activos de tu tienda (transferencia, efectivo, etc.), cada uno con su interruptor para ocultarlo en el modal. El plugin solo los lee: no modifica el checkout ni ningún método de pago de WooCommerce.
* Cada método es configurable (solo para el modal): nombre, descripción, descuento o recargo, y un solo pago o cuotas con interés. Podés agregar métodos propios.
* Si Mercado Pago está desactivado, el plugin sigue funcionando con tus cuotas manuales.
* Con más de un método activo, el modal pregunta primero "¿Cómo te gustaría realizar el pago?".
* En Mercado Pago: primero las tarjetas, luego el banco y recién después las cuotas.
* Puede reutilizar las credenciales del plugin oficial de Mercado Pago para WooCommerce o usar un Access Token propio.
* Diseño responsive: en celulares el modal se muestra como panel deslizante desde abajo (bottom sheet).
* Textos, colores y posición del botón configurables; shortcode `[liser_mpim_button]`.
* Optimizado: datos en caché, carga diferida y animaciones livianas.

**Autor:** Liser Developer - https://liser.net/

**Uso de inteligencia artificial:** este plugin fue desarrollado con asistencia de IA (Claude, de Anthropic). Se recomienda probarlo en un entorno de pruebas antes de usarlo en producción.

Plugin independiente: no está afiliado ni respaldado por Mercado Pago. Mercado Pago es una marca de sus respectivos titulares.

== External services ==

Con la integración de Mercado Pago activa, el servidor de tu sitio se conecta a la API de Mercado Pago para obtener los medios de pago aceptados y las cuotas disponibles para el monto del producto.

* Servicio: API de Mercado Pago (https://api.mercadopago.com)
* Datos enviados: el monto del producto y el identificador del medio de pago elegido, junto con el Access Token del comercio. No se envían datos personales de los clientes ni datos de tarjetas.
* Términos y privacidad: https://www.mercadopago.com.ar/developers/es/docs/resources/legal/terms-and-conditions

== Installation ==

1. Subí la carpeta `mp-installments-modal` a `/wp-content/plugins/` o instalá el .zip desde Plugins > Añadir nuevo > Subir plugin.
2. Activá el plugin (requiere WooCommerce).
3. Entrá a WooCommerce > MP Calculadora de Cuotas, configurá la conexión y usá "Probar conexión".

== Frequently Asked Questions ==

= ¿Pide datos de la tarjeta? =
No. El cliente solo elige la marca de su tarjeta.

= ¿El Access Token se expone en la página? =
No. Solo se usa en el servidor.

= ¿Los valores son exactos? =
Se consultan por marca de tarjeta; el costo final puede variar según el banco emisor y se confirma al pagar.

== Changelog ==

= 1.5.2 =
* Estilo del botón configurable en Apariencia: espaciado interno (padding), margen exterior, tamaño del texto, negrita y subrayado.
* El shortcode ahora es [liser_mpim_button].
* Corrección: los colores configurados se aplican también cuando el CSS se carga en el <head>.

= 1.5.1 =
* Todas las clases CSS, ids, variables CSS, handles, variables JS y acciones AJAX ahora llevan el prefijo liser-mpim- (liser_mpim_ en AJAX) para identificar el plugin y evitar conflictos con otros. Los ajustes guardados no cambian.

= 1.5.0 =
* Seguridad: guardar ajustes con el mismo permiso que el menú (WooCommerce), opción para borrar el Access Token guardado, límite de consultas por IP y global, logos solo desde dominios de Mercado Pago/Libre, uninstall.php que borra ajustes y cachés, archivos index.php.
* Rendimiento: assets minificados (JS 33→18 KB, CSS 17→14 KB; ~6 KB y ~3,5 KB con gzip), CSS en el <head> en la ficha de producto, panel de ajustes cargado solo en el administrador, lectura de credenciales solo cuando hace falta, menos precarga de imágenes y listeners solo en el botón.
* Panel de ajustes reorganizado en pestañas nativas de WordPress (Mercado Pago, Canales de venta, Métodos de pago, Apariencia); el cuadro "Acerca de" pasó al final.
* Canales de venta opcionales (ej. Online / Sucursal): el modal pregunta dónde se realiza la compra y muestra los métodos de ese canal. Cada método elige en qué canales se muestra.

= 1.4.0 =
* Nuevo diseño del modal en dos pantallas: elegir método (tarjetas con ícono, descripción y chip de descuento/recargo) y detalle con oferta, mejor cuota sin interés y "Otras cuotas".
* Nuevas opciones por método: Ícono y Etiqueta destacada (cinta sobre la tarjeta).
* Botón "Volver" y cierre rojo; panel inferior en celulares.
* Mercado Pago: tarjetas con logo y nombre chico en una fila, banco en un selector desplegable, cuotas sin interés en verde, y el costo se muestra como "Interés" y "CFT anual".

= 1.3.0 =
* Los métodos de pago activos en WooCommerce aparecen solos en el panel, con interruptor para mostrarlos u ocultarlos en el modal (solo lectura: no modifica la tienda).
* Si un método se desactiva en WooCommerce, deja de mostrarse en el modal.

= 1.2.0 =
* Integración con Mercado Pago activable/desactivable.
* Métodos de pago configurables (nombre, descripción, descuento/recargo, un pago o cuotas con interés).
* El modal pregunta cómo pagar y, en Mercado Pago, muestra tarjeta, banco y recién después las cuotas.
* Migración automática de la configuración de la 1.1.

= 1.1.2 =
* Información del plugin, autoría y aviso de uso de IA.

= 1.1.1 =
* Mejoras de rendimiento en la apertura del modal.

= 1.1.0 =
* El cliente elige la tarjeta (sin escribir datos); consulta de cuotas desde el servidor.

= 1.0.0 =
* Versión inicial.
