# StockPuente Sync for Mercado Libre

Plugin gratuito y de código abierto que publica los productos de tu tienda WooCommerce en Mercado Libre y mantiene el stock sincronizado en ambos sentidos.

Se conecta directamente con Mercado Libre mediante una aplicación tuya: no hay suscripciones ni servidores intermedios, y tus credenciales se quedan en tu WordPress.

> **Versión inicial (0.2.x).** Pruébalo primero con uno o dos productos antes de publicar todo tu catálogo.

## Contenido

- [Qué hace](#qué-hace)
- [Qué no hace todavía](#qué-no-hace-todavía)
- [Requisitos](#requisitos)
- [1. Instalar el plugin en WordPress](#1-instalar-el-plugin-en-wordpress)
- [2. Crear la aplicación en Mercado Libre](#2-crear-la-aplicación-en-mercado-libre)
- [3. Conectar la tienda](#3-conectar-la-tienda)
- [4. Configurar las opciones](#4-configurar-las-opciones)
- [5. Publicar productos](#5-publicar-productos)
- [Cómo funciona la sincronización](#cómo-funciona-la-sincronización)
- [Problemas frecuentes](#problemas-frecuentes)
- [Actualizar y desinstalar](#actualizar-y-desinstalar)
- [Apoyar el proyecto](#apoyar-el-proyecto)
- [Licencia](#licencia)

## Qué hace

- **Publica productos** uno por uno o en bloque, con la categoría que sugiere Mercado Libre según el título.
- **Completa atributos** con los datos de WooCommerce: SKU, GTIN, marca, nombre y los atributos del producto que se llamen igual que en Mercado Libre.
- **Avisa qué falta** antes de publicar: imágenes, precio, stock, descripción o atributos obligatorios.
- **Actualiza las publicaciones** cuando cambias el precio, el stock o las imágenes en WooCommerce.
- **Descuenta el stock en WooCommerce** cuando vendes en Mercado Libre, y lo devuelve si la venta se cancela.
- **Vincula publicaciones que ya tienes** en Mercado Libre, por SKU o a mano, para no duplicarlas.
- **Aplica un recargo opcional** al precio para cubrir la comisión de Mercado Libre.

Países disponibles: Argentina, Brasil, Chile, Colombia, Ecuador, México, Perú y Uruguay.

## Qué no hace todavía

- No publica productos variables, solo productos simples.
- No importa productos de Mercado Libre a WooCommerce. WooCommerce es siempre el catálogo principal.
- No crea pedidos en WooCommerce por las ventas de Mercado Libre: solo ajusta el stock.
- No actualiza el título, la descripción, la categoría ni los atributos de una publicación ya creada. Esos cambios se hacen en Mercado Libre.

## Requisitos

- WordPress 6.2 o superior
- WooCommerce 8.0 o superior
- PHP 7.4 o superior
- Un sitio público con HTTPS: Mercado Libre debe poder enviarle avisos y descargar las imágenes
- Una cuenta de vendedor de Mercado Libre

## 1. Instalar el plugin en WordPress

1. En la página de este repositorio, pulsa **Code → Download ZIP**.
2. En tu WordPress, ve a **Plugins → Añadir nuevo → Subir plugin**.
3. Elige el archivo ZIP, pulsa **Instalar ahora** y luego **Activar**.
4. Ve a **Ajustes → Enlaces permanentes**, elige **Nombre de la entrada** y guarda. Con la opción "Simple", las direcciones que necesita Mercado Libre quedan en un formato poco conveniente.
5. Abre **WooCommerce → Mercado Libre**. En el recuadro **1. Crea tu app en Mercado Libre** verás dos direcciones que usarás en el siguiente paso:

| Dirección | Ejemplo |
|---|---|
| URI de redirect | `https://tutienda.com/wp-json/mlws/v1/oauth` |
| URL de notificaciones | `https://tutienda.com/wp-json/mlws/v1/notifications/CLAVE-SECRETA` |

Copia siempre las que muestra tu plugin, no las del ejemplo. La URL de notificaciones incluye una clave secreta: no la compartas.

## 2. Crear la aplicación en Mercado Libre

La aplicación es el permiso con el que tu tienda se comunica con tu cuenta de Mercado Libre. Se crea una sola vez.

Este es el resumen. La [guía detallada con capturas](docs/registrar-aplicacion-mercadolibre.md) explica cada pantalla y cada campo.

### Entrar al DevCenter

Abre el DevCenter de tu país e inicia sesión **con la cuenta que vende**:
[Argentina](https://developers.mercadolibre.com.ar/devcenter) ·
[Brasil](https://developers.mercadolivre.com.br/devcenter) ·
[Chile](https://developers.mercadolibre.cl/devcenter) ·
[Colombia](https://developers.mercadolibre.com.co/devcenter) ·
[Ecuador](https://developers.mercadolibre.com.ec/devcenter) ·
[México](https://developers.mercadolibre.com.mx/devcenter) ·
[Perú](https://developers.mercadolibre.com.pe/devcenter) ·
[Uruguay](https://developers.mercadolibre.com.uy/devcenter)

En **Mis aplicaciones**, pulsa **Crear nueva aplicación**. Si el botón está gris, tu cuenta todavía no está habilitada: completa el formulario de solicitud que muestra Mercado Libre y espera a que se active.

### Completar los datos

1. **Información básica:** escribe un nombre y una descripción, deja apagada la opción **Es aplicación de test**, elige el propósito **Personal** y el uso **Gestionar publicaciones de productos**.
2. **Configuración y scopes:** usa estos valores.

| Campo | Valor |
|---|---|
| Redirect URIs | La **URI de redirect** del plugin, idéntica |
| Flujos OAuth | **Authorization Code** y **Refresh Token** |
| Requiere PKCE | Sin marcar |
| Negocios | **Mercado Libre** |
| Permiso "Publicación y sincronización" | **Lectura y escritura** |
| Permiso "Venta y envíos de un producto" | **Lectura** (o lectura y escritura, si no hay otra opción) |
| Permiso "Usuarios" | Como viene |
| Otros permisos | Sin acceso |

3. **Tópicos:** activa **Orders** (con **orders_v2**, si aparece) e **Items**.
4. **Notificaciones callbacks URL:** pega la **URL de notificaciones** del plugin.
5. Acepta los términos y pulsa **Solicitar validación**.

> **No olvides Refresh Token.** Sin ese flujo, la conexión se pierde a las 6 horas.

Mercado Libre revisa la aplicación. Cuando la apruebe, aparecerá habilitada en **Mis aplicaciones**.

## 3. Conectar la tienda

1. En **Mis aplicaciones**, abre tu aplicación y copia el **Client ID** y el **Client Secret**.
2. En tu WordPress, ve a **WooCommerce → Mercado Libre**, pégalos, elige tu país y guarda los cambios.
3. Pulsa **Conectar con Mercado Libre** y autoriza el acceso.
4. Comprueba que aparezca **Conectado como** seguido de tu usuario.

**No compartas tu Client Secret** ni lo incluyas en capturas o reportes de errores.

## 4. Configurar las opciones

En **WooCommerce → Mercado Libre**:

| Opción | Para qué sirve |
|---|---|
| Tipo de publicación | Clásica, Premium o Gratuita. |
| Condición | Nuevo o usado. Se aplica a todos los productos que publiques. |
| Recargo de precio (%) | Se suma al precio de WooCommerce. Con 0 se publica el mismo precio. |
| Stock para productos sin inventario | Cantidad que se publica si el producto está en existencia pero no gestiona stock. |
| Categorías que son kits | Sus productos se publican con "Es kit: Sí" cuando Mercado Libre tiene ese campo. |

## 5. Publicar productos

### Antes de publicar

Cada producto debe ser **simple**, estar **publicado** en WooCommerce y tener:

- Nombre y descripción
- SKU
- Precio y al menos una unidad en stock
- Al menos una imagen, y todas de 500 px o más en su lado mayor (Mercado Libre recomienda 1200 × 1200 px)
- Los atributos obligatorios de su categoría de Mercado Libre

Algunas categorías exigen además un código de barras real (GTIN o EAN). Escríbelo en el campo correspondiente de la pestaña **Inventario** del producto.

### Si ya vendes en Mercado Libre: vincula primero

1. Ve a **WooCommerce → Vincular con ML** y pulsa **Buscar mis publicaciones**.
2. Vincula las que coincidan por SKU. Para las demás, escribe el ID o el SKU del producto de WooCommerce.

> **Atención:** al vincular, WooCommerce reemplaza en Mercado Libre el precio, el stock y las fotos de la publicación.

### Un producto

1. Edita el producto y busca la caja **Mercado Libre**.
2. Marca **Publicar y sincronizar en Mercado Libre**.
3. Pulsa **Sugerir según el título** y elige la categoría. Después de publicar, el plugin no permite cambiarla.
4. Completa los atributos obligatorios que falten y guarda el producto. Los que ya estén en la pestaña **Atributos** de WooCommerce con el mismo nombre y un solo valor se usan solos.

La publicación se crea en segundo plano. La columna **Mercado Libre** del listado de productos muestra su estado.

### Varios productos

1. Ve a **WooCommerce → Publicar en bloque**.
2. Filtra por precio mínimo y por categorías para incluir o excluir.
3. Pulsa **Analizar productos** y revisa la categoría propuesta para cada uno.
4. Selecciona los que quieras y pulsa **Publicar seleccionados**.

Los productos ya publicados muestran su estado actual en Mercado Libre. Si Mercado Libre finalizó una publicación, verás el motivo cuando esté disponible.

## Cómo funciona la sincronización

| Cuando pasa esto | El plugin hace esto |
|---|---|
| Cambias precio, stock o imágenes en WooCommerce | Actualiza la publicación en Mercado Libre. |
| Pasas a borrador un producto publicado | Envía stock 0 a Mercado Libre. |
| Se paga una venta en Mercado Libre | Descuenta las unidades en WooCommerce. |
| Se cancela una venta ya descontada | Devuelve las unidades a WooCommerce. |
| Cambia el estado de una publicación en Mercado Libre | Actualiza el estado que ves en WooCommerce. |

- El stock de las ventas solo se ajusta en productos con la **gestión de inventario** de WooCommerce activada.
- Si cambias el precio o el stock directamente en Mercado Libre, WooCommerce no lo toma y puede sobrescribirlo en la siguiente actualización.
- Los cambios se envían en segundo plano y pueden tardar unos minutos, sobre todo si tu sitio recibe pocas visitas.

## Problemas frecuentes

| Problema | Qué revisar |
|---|---|
| Mercado Libre rechaza la conexión | La URI de redirect debe ser idéntica en la aplicación y en el plugin. Revisa también el Client Secret. |
| La conexión se pierde a las pocas horas | Que la aplicación tenga marcado el flujo **Refresh Token**. |
| Las ventas no descuentan stock | La URL de notificaciones, el tópico **Orders** y que el producto gestione inventario. |
| "Para publicar falta…" | Completa los datos que indica el mensaje. |
| "Ya existe la publicación … con este SKU" | Vincúlala en **WooCommerce → Vincular con ML** en vez de crear otra. |
| Mercado Libre rechaza una imagen | Usa una de al menos 1200 × 1200 px y comprueba que su dirección sea pública. |

Hay más casos y soluciones en las [preguntas frecuentes](docs/preguntas-frecuentes.md).

El detalle de cada error queda en **WooCommerce → Estado → Registros**, en la fuente `mercadolibre-sync`.

¿Encontraste un error? [Abre un issue](https://github.com/jamontesg/stockpuente-sync-for-mercado-libre/issues) con los pasos para reproducirlo y el mensaje del registro, sin credenciales ni datos de clientes.

## Actualizar y desinstalar

**Actualizar:** descarga de nuevo el ZIP, súbelo desde **Plugins → Añadir nuevo → Subir plugin** y confirma que quieres reemplazar la versión instalada. Si vienes de la 0.2.7 o anterior, copia también la nueva **URL de notificaciones** en el DevCenter: sin ella, las ventas no descuentan stock. Los cambios de cada versión están en [readme.txt](readme.txt).

**Desinstalar:** al borrar el plugin se eliminan los ajustes, las credenciales y la conexión. Se conservan los vínculos entre productos y publicaciones, por si lo reinstalas. Tus publicaciones en Mercado Libre no se borran.

## Apoyar el proyecto

El plugin es gratis. Si te resulta útil, puedes apoyar su desarrollo con una [donación por PayPal](https://paypal.me/jamontes).

## Licencia

[GPLv3](LICENSE).

Este proyecto es independiente: no está afiliado a Mercado Libre, WooCommerce ni WordPress, ni cuenta con su respaldo. Las marcas pertenecen a sus respectivos dueños.
