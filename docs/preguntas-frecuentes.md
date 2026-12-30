# Preguntas frecuentes

Respuestas a los problemas que aparecen al usar StockPuente en una tienda real. Para la instalación, consulta el [README](../README.md); para crear la aplicación, la [guía del DevCenter](registrar-aplicacion-mercadolibre.md).

- [Notificaciones y stock](#notificaciones-y-stock)
- [Conexión y actualizaciones](#conexión-y-actualizaciones)
- [Categorías y títulos](#categorías-y-títulos)
- [Atributos y descripción](#atributos-y-descripción)
- [Imágenes](#imágenes)
- [Estado de las publicaciones](#estado-de-las-publicaciones)
- [Precios y envíos](#precios-y-envíos)

## Notificaciones y stock

### Vendí en Mercado Libre y el stock no bajó en WooCommerce. ¿Por qué?

Lo más común es que Mercado Libre no pueda avisarle a tu tienda. Revisa, en este orden:

1. **La URL de notificaciones.** Cópiala de **WooCommerce → Mercado Libre** y compárala con **Notificaciones callbacks URL** de tu aplicación en el DevCenter. Deben ser idénticas, incluida la clave larga del final, sin puntos ni espacios de más.
2. **Los tópicos.** **Orders** (`orders_v2`) e **Items** deben estar marcados. Mercado Libre puede desactivarlos si los avisos fallan, así que revísalos aunque ya los hubieras marcado.
3. **El inventario.** El producto debe tener activada la gestión de inventario en WooCommerce.
4. **La fecha.** Las ventas anteriores a la conexión de la cuenta no descuentan stock.

### Actualicé desde la 0.2.7 o una versión anterior y dejaron de llegar los avisos

Desde la 0.2.8, la URL de notificaciones incluye una clave secreta y la dirección anterior ya no funciona. **Copia la nueva en el DevCenter**; actualizar el plugin no la cambia allá.

| Versión | URL de notificaciones |
|---|---|
| 0.2.7 y anteriores | `https://tutienda.com/wp-json/mlws/v1/notifications` |
| 0.2.8 en adelante | `https://tutienda.com/wp-json/mlws/v1/notifications/CLAVE-SECRETA` |

El DevCenter puede mostrar la dirección vieja con una marca verde. Eso no significa que funcione.

### ¿Cómo compruebo que las notificaciones funcionan?

1. Pausa una publicación en Mercado Libre.
2. Espera 2 o 3 minutos. **No abras Publicar en bloque**: esa página consulta el estado por su cuenta y la prueba no serviría.
3. Abre **Productos** en WordPress y mira la columna **Mercado Libre**. Si dice "Pausada", los avisos llegan.
4. Reactiva la publicación.

Si no cambia, corrige la URL y los tópicos, y **haz un cambio nuevo** para repetir la prueba: los avisos perdidos pueden no reenviarse.

Esta prueba usa el tópico **Items**. Las ventas usan **Orders**, así que comprueba también el stock después de tu primera venta.

### La URL es correcta y aun así no se actualiza

En **WooCommerce → Estado → Acciones programadas**, busca `mlws_refresh_item` (publicaciones) o `mlws_process_order` (ventas):

| Qué ves | Qué significa |
|---|---|
| No aparece | El aviso no llegó. Revisa la URL, los tópicos y si un firewall lo bloquea. |
| Pendiente | Llegó, pero WordPress no ha procesado la cola. Revisa que WP-Cron funcione. |
| Completada o fallida | Llegó y se procesó. Mira el detalle en **Estado → Registros**, fuente `mercadolibre-sync`. |

### ¿Debo mantener en secreto la URL de notificaciones?

Sí. No la publiques ni la incluyas en capturas. Aun así, el plugin confirma cada venta con Mercado Libre antes de tocar el stock y no descuenta la misma venta dos veces.

### ¿Los cambios de mi tienda también usan el webhook?

No. El webhook va de Mercado Libre a tu tienda. Los cambios de precio, stock e imágenes van de WooCommerce a Mercado Libre por su API, en segundo plano. Por eso puede funcionar un sentido y el otro no.

## Conexión y actualizaciones

### La conexión se pierde a las pocas horas

Tu aplicación no tiene marcado el flujo **Refresh Token**. Actívalo en el DevCenter y vuelve a conectar.

### Mercado Libre dice que mi aplicación no está certificada

Es normal: la aplicación es tuya y de uso personal. Puedes autorizarla y usar el plugin.

### ¿Puedo borrar el plugin y volver a instalarlo?

Al borrarlo desde WordPress se eliminan los ajustes, las credenciales y la conexión, y la URL de notificaciones cambia. Para actualizar, sube el ZIP nuevo y elige **reemplazar** el actual.

### Usaba la versión llamada "Mercado Libre Sync for WooCommerce"

Es el mismo plugin con el nombre anterior, y ambos comparten los ajustes. Desactiva el viejo y **no lo borres desde WordPress**, porque eliminarías también la conexión de StockPuente. Borra solo su carpeta, `wp-content/plugins/wc-mercadolibre-sync`, por SFTP o con el administrador de archivos de tu hosting.

Si lo desactivaste después de activar StockPuente, desactiva y vuelve a activar StockPuente una vez.

## Categorías y títulos

### Mercado Libre finalizó mi publicación por "categoría incorrecta"

La categoría se sugiere a partir del título. Si el título no dice qué es el producto, la sugerencia puede ser absurda: "Promoción 3 productos" puede terminar en Licores. Para corregirlo:

1. Abre el producto en WordPress y, **antes de cambiar o guardar nada**, pulsa **Desvincular** en la caja **Mercado Libre**.
2. Cambia el nombre por uno que describa el producto.
3. Elige la categoría y espera a que aparezca su nombre al lado. Comprueba que sea la correcta. **Cambiar el título no cambia la categoría.**
4. Marca **Publicar y sincronizar en Mercado Libre** y guarda.
5. Cuando se publique, vuelve a abrir el producto y confirma que la categoría sea la que elegiste.

No uses **Volver a publicar** en Mercado Libre: la publicación nueva no quedaría vinculada a tu tienda.

Corrige la categoría antes de volver a publicar. Repetir el mismo error puede afectar tu cuenta.

### Cambié la categoría, pero se publicó con la anterior

Es un fallo de la 0.2.11 y anteriores, corregido en la **0.2.12**. Si guardabas el producto y pulsabas **Desvincular** enseguida, la sincronización que quedaba en cola creaba otra publicación con la categoría vieja, y tu cambio se ignoraba sin avisar.

Desde la 0.2.12, desvincular cancela lo que esté en cola y, si la publicación había terminado, borra también la categoría. Si no puedes actualizar todavía, comprueba en **WooCommerce → Estado → Acciones programadas** que no haya ninguna `mlws_sync_product` pendiente antes de desvincular.

### ¿Cómo sé en qué categoría se publicó si Mercado Libre no me deja abrir la publicación?

Es normal que no puedas abrir una publicación finalizada. Mira el campo **Categoría de Mercado Libre** del producto en WordPress. Hazlo antes de desvincular.

### ¿Cómo evito que pase?

- Usa títulos que digan **qué es, la marca y el contenido**. Evita "Promoción", "Combo" u "Oferta" a secas.
- Antes de publicar en bloque, lee el nombre que aparece debajo de cada categoría.
- Después de publicar, mira la comisión. Si es muy distinta de la de tus productos parecidos, revisa la categoría.

### El título se publicó cortado

Cada categoría tiene un máximo, normalmente 60 caracteres. El plugin corta en la última palabra completa. Pon lo importante al principio.

## Atributos y descripción

### Dice que falta un atributo, pero ya lo tengo en WooCommerce

Desde la 0.2.9, el plugin usa los datos de la pestaña **Atributos** del producto si:

- El nombre coincide con el que pide Mercado Libre, por ejemplo "Volumen de la unidad". No importan las mayúsculas ni las tildes.
- Tiene **un solo valor**. Con varios, el plugin no puede saber cuál corresponde.

Lo que escribas en la caja **Mercado Libre** tiene prioridad.

### Los campos Marca y Nombre salen vacíos en la caja Mercado Libre

Es normal. La marca y el nombre se toman de WooCommerce al publicar, aunque ahí no se muestren. Escribe en esos campos solo si quieres enviar otro valor.

### Mercado Libre exige un código de barras

Algunas categorías, como Cuidado Facial, piden un GTIN o EAN real y no aceptan declarar que el producto no lo tiene. Escríbelo en la pestaña **Inventario** del producto.

### Cambié la descripción en WooCommerce y no cambió en Mercado Libre

La descripción, el título, la categoría y los atributos se envían solo al publicar. Después, edítalos en Mercado Libre. Lo que sí se actualiza es el precio, el stock y las imágenes.

## Imágenes

### ¿Qué tamaño deben tener?

Usa **1200 × 1200 px o más**. El plugin bloquea las de menos de 500 px y avisa si miden menos de 1200 px.

Mercado Libre recorta los márgenes antes de medir, así que una imagen que parece suficiente puede ser rechazada. En nuestras pruebas falló una de 640 × 640 px y otra de 840 × 840 px, y se aceptaron de 1080 × 1080 px en adelante.

## Estado de las publicaciones

### Acabo de publicar y aparece pausada o inactiva

Es temporal: Mercado Libre está verificando las fotos y la activa sola. Si sigue así después de unas horas, revisa las imágenes.

### En Mercado Libre está activa, pero el plugin dice otra cosa

Abre **Publicar en bloque** y pulsa **Analizar productos** para consultar el estado en ese momento. Si se corrige ahí, pero no se actualiza solo, el problema son las [notificaciones](#notificaciones-y-stock).

En la 0.2.10 y anteriores, esa consulta falla porque Mercado Libre retiró la que usaba el plugin. Actualiza a la 0.2.11 o posterior.

## Precios y envíos

### ¿Por qué mi publicación ofrece envío gratis si no lo configuré?

Lo activa Mercado Libre, no el plugin. En Colombia, los productos nuevos desde unos **$60.000** deben ofrecerlo, y el vendedor asume el costo. El monto cambia según el país y con el tiempo; consulta el vigente en el simulador de costos de tu cuenta.

### ¿Cómo compenso la comisión y el envío?

Con **Recargo de precio (%)**, en **WooCommerce → Mercado Libre**. Se aplica a **todos** los productos, así que revisa que no haga pasar a los más baratos del monto de envío gratis.

---

¿Tu problema no está aquí? [Abre un issue](https://github.com/jamontesg/stockpuente-sync-for-mercado-libre/issues) con los pasos y el mensaje del registro, sin credenciales, sin la URL de notificaciones y sin datos de clientes.
