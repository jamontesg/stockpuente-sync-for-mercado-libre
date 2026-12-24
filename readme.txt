=== Mercado Libre Sync for WooCommerce ===
Contributors: TU_USUARIO_WPORG
Donate link: https://paypal.me/jamontes
Tags: mercadolibre, mercado libre, woocommerce, marketplace, stock
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.2.7
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Publica tus productos de WooCommerce en Mercado Libre y sincroniza el stock en ambos sentidos. Gratis, sin suscripciones y sin servidores intermedios.

== Description ==

* Conexión directa con tu propia app de Mercado Libre (OAuth). Tus credenciales y tokens se quedan en tu WordPress.
* Publica productos simples con categoría sugerida automáticamente y sus atributos obligatorios.
* Cuando cambias precio, stock o imágenes en WooCommerce, se actualiza la publicación.
* Cuando vendes en Mercado Libre, se descuenta el stock en WooCommerce (y se devuelve si la venta se cancela).
* Recargo de precio opcional para cubrir la comisión.
* Compatible con el modelo "User Products" de Mercado Libre.

Países: Colombia, Argentina, México, Chile, Perú, Uruguay, Brasil y Ecuador.

== Installation ==

1. Sube el plugin y actívalo (requiere WooCommerce y HTTPS).
2. Ve a WooCommerce > Mercado Libre y sigue los pasos para crear tu app en el DevCenter de Mercado Libre.
3. Pega el Client ID y el Client Secret, guarda y pulsa "Conectar con Mercado Libre".
4. En cada producto, marca "Publicar y sincronizar en Mercado Libre" y elige la categoría.

== Changelog ==

= 0.2.7 =
* Publicar en bloque analiza automáticamente al abrir la página si hay filtros guardados.

= 0.2.6 =
* Publicar en bloque recuerda los últimos filtros usados (precio mínimo y categorías).

= 0.2.5 =
* El título se corta en la última palabra completa, según el máximo de caracteres de la categoría de Mercado Libre.

= 0.2.4 =
* El atributo "Nombre" se completa con el nombre del producto cuando la categoría de Mercado Libre lo pide.
* Nuevo ajuste "Categorías que son kits": sus productos se publican con "Es kit: Sí".

= 0.2.3 =
* Publicar en bloque: se pueden marcar varias categorías de WooCommerce para incluir y otras para excluir.

= 0.2.2 =
* Las imágenes de menos de 500 px bloquean la publicación y aparecen en "Para publicar falta".
* Aviso (sin bloquear) en la ficha y en la publicación en bloque para imágenes de menos de 1200 px.

= 0.2.1 =
* Si Mercado Libre rechaza una publicación, el registro guarda lo enviado y la respuesta completa.

= 0.2.0 =
* Publicación en bloque (WooCommerce > Publicar en bloque) con filtro por precio mínimo y categoría.
* Categoría y atributos sugeridos por Mercado Libre, también en la ficha del producto.
* La marca de WooCommerce se envía como atributo "Marca".
* Si el producto no tiene GTIN, se declara "El producto no tiene código registrado" cuando la categoría lo pide.
* Solo los atributos obligatorios bloquean la publicación.

= 0.1.0 =
* Primera versión: conexión OAuth, publicación de productos simples, sincronización de stock y vinculación de publicaciones existentes (por SKU o a mano).
