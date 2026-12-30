# Cómo registrar tu aplicación en Mercado Libre

Para conectar tu tienda WooCommerce con Mercado Libre, el plugin usa una **aplicación propia** que tú registras en el portal de desarrolladores de Mercado Libre (DevCenter). Así tus credenciales quedan solo en tu WordPress y no dependes de ningún servidor intermedio.

El registro se hace una sola vez y toma unos minutos, más el tiempo que Mercado Libre tarde en aprobar la aplicación.

> Las pantallas de Mercado Libre pueden variar según el país y cambiar con el tiempo. Esta guía muestra el proceso tal como se veía en diciembre de 2026 en Colombia.

---

## Antes de empezar

Necesitas:

- **Tu cuenta de vendedor de Mercado Libre.** La aplicación debe quedar a nombre de la cuenta que vende, porque es la que el plugin va a conectar.
- **Tu sitio con HTTPS.** Mercado Libre exige direcciones `https://`.
- **El plugin instalado y activado** en tu WordPress.
- **Enlaces permanentes distintos de "Simple".** Ve a **Ajustes → Enlaces permanentes** (*Settings → Permalinks*), elige **"Nombre de la entrada"** (*Post name*) y guarda. Con la opción "Simple", las direcciones del plugin llevan `?rest_route=`, y es mejor evitar que la dirección de retorno ya incluya parámetros.

### Copia las dos direcciones del plugin

En tu WordPress, ve a **WooCommerce → Mercado Libre**. En el recuadro **"1. Crea tu app en Mercado Libre"** hay dos cajas de texto. Haz clic en cada una para seleccionar su contenido y cópialo:

| En el plugin | Ejemplo | Dónde va en Mercado Libre |
|---|---|---|
| URI de redirect | `https://tutienda.com/wp-json/mlws/v1/oauth` | **Redirect URIs** |
| URL de notificaciones | `https://tutienda.com/wp-json/mlws/v1/notifications/CLAVE-SECRETA` | **Notificaciones callbacks URL** |

Usa siempre las que muestra tu plugin: Mercado Libre exige que la URI de redirect coincida exactamente.

---

## Paso 1. Entra al DevCenter de tu país

| País | DevCenter |
|---|---|
| Argentina | https://developers.mercadolibre.com.ar/devcenter |
| Brasil | https://developers.mercadolivre.com.br/devcenter |
| Chile | https://developers.mercadolibre.cl/devcenter |
| Colombia | https://developers.mercadolibre.com.co/devcenter |
| Ecuador | https://developers.mercadolibre.com.ec/devcenter |
| México | https://developers.mercadolibre.com.mx/devcenter |
| Perú | https://developers.mercadolibre.com.pe/devcenter |
| Uruguay | https://developers.mercadolibre.com.uy/devcenter |

Inicia sesión con tu cuenta de vendedor.

- **Si ves una pantalla de Mercado Pago:** es normal que el inicio de sesión o la verificación de identidad pasen por Mercado Pago, porque ambas plataformas usan la misma cuenta. Si te pide verificar tu identidad o los datos de tu comercio, complétalo y vuelve a abrir el enlace del DevCenter.
- **Si te pregunta "¿Deseas vincular tu cuenta de Mercado Libre para trabajar con nuestra API?":** elige **Vincular** si la cuenta que aparece es tu cuenta de vendedor, o **Vincular otra cuenta** si no lo es.

## Paso 2. Crea la aplicación

En **Mis aplicaciones**, pulsa **+ Crear nueva aplicación**.

**Si el botón aparece gris (desactivado):** tu cuenta todavía no está habilitada para crear aplicaciones. Mercado Libre te mostrará un formulario de solicitud ("Application Creation Request"). Complétalo con los mismos datos de esta guía (descripción, uso previsto y URI de redirect) y envíalo. Cuando tu cuenta quede habilitada, el botón se activa. Puede que no recibas ninguna notificación, así que vuelve a revisar **Mis aplicaciones** de vez en cuando.

## Paso 3. Información básica

![Formulario de información básica](images/01-informacion-basica.png)

| Campo | Qué poner |
|---|---|
| **Es aplicación de test** | Apagado, para conectar tu tienda real. |
| **Nombre** | Un nombre único, por ejemplo el de tu tienda seguido de "Sync". |
| **Nombre corto** | Una versión corta del nombre. |
| **Descripción** | `Sincroniza productos, precio y stock entre WooCommerce y Mercado Libre.` |
| **¿Cuál es el propósito de tu solución?** | **Personal**: la aplicación solo conecta tu propia cuenta. |
| **¿Cuántos usuarios tendrá tu solución?** | El rango más bajo. |
| **¿Cuál es el uso previsto de la aplicación?** | **Gestionar publicaciones de productos**. |
| **Describe qué hará la aplicación** (máx. 200) | `Plugin de WooCommerce que publica los productos de la tienda en Mercado Libre y mantiene precio y stock sincronizados en ambos sentidos.` |
| **Enlace de demostración** | La dirección de tu tienda, por ejemplo `https://tutienda.com`. |
| **Logo** | Opcional: un archivo .png de máximo 1 MB. |

Pulsa **Continuar**.

## Paso 4. Configuración y scopes

![Configuración y scopes](images/02-configuracion-y-scopes.png)

**Redirect URIs:** pega la **URI de redirect** que copiaste del plugin.

**Flujos OAuth:**

| Opción | Marcar | Por qué |
|---|---|---|
| Authorization Code | ✅ Sí | Es el flujo con el que conectas tu cuenta. |
| **Refresh Token** | ✅ **Sí, es indispensable** | El plugin renueva el acceso automáticamente cada 6 horas. Sin este flujo, la conexión se pierde a las 6 horas. |
| Client Credentials | No | El plugin no lo usa. |

**Requiere PKCE:** **sin marcar**. El plugin no usa PKCE, y si lo activas la conexión falla.

**Negocios:** marca **Mercado Libre**.

**Permisos:**

| Permiso | Acceso | Para qué lo usa el plugin |
|---|---|---|
| Usuarios | Lectura y escritura (viene así) | Identificar tu cuenta. |
| **Publicación y sincronización** | **Lectura y escritura** | Crear y actualizar tus publicaciones. |
| **Venta y envíos de un producto** | **Lectura** (o "Lectura y escritura" si no hay solo lectura) | Leer tus ventas para descontar el stock en WooCommerce. |
| Todos los demás | Sin acceso | No se usan. |

## Paso 5. Tópicos

![Lista de tópicos](images/03-topicos.png)

Despliega y activa estos tópicos:

- **Orders:** avisa al plugin de cada venta, para descontar el stock. Si dentro aparece **orders_v2**, actívalo.
- **Items:** avisa de cambios en tus publicaciones, como pausas o moderaciones.

Los demás no son necesarios.

## Paso 6. Notificaciones y envío

![Notificaciones y envío de la solicitud](images/04-notificaciones-y-envio.png)

1. En **Notificaciones callbacks URL**, pega la **URL de notificaciones** que copiaste del plugin.
2. Acepta los Términos y Condiciones y marca el captcha.
3. Pulsa **Solicitar validación**.

Mercado Libre revisa la aplicación. Si la aprueba, aparece habilitada en **Mis aplicaciones**. Si la rechaza, te avisa por correo.

## Paso 7. Conecta el plugin

Cuando la aplicación esté aprobada:

1. Ábrela en **Mis aplicaciones** y copia su **Client ID** y su **Client Secret** (clave secreta).
2. En tu WordPress, ve a **WooCommerce → Mercado Libre**, pégalos en los campos **Client ID** y **Client Secret**, elige tu país y pulsa **Guardar cambios**.
3. Pulsa **Conectar con Mercado Libre**, autoriza el acceso y vuelve a tu tienda. Debe aparecer el mensaje **"Conectado como …"** con tu usuario.

**No compartas tu Client Secret con nadie:** con él, cualquiera podría actuar en nombre de tu aplicación.

---

## Problemas frecuentes

| Problema | Qué revisar |
|---|---|
| "Mercado Libre rechazó la conexión" al conectar | Que la URI de redirect de la aplicación sea **idéntica** a la que muestra el plugin, y que el Client Secret esté bien copiado. |
| La conexión se pierde a las pocas horas | Que el flujo **Refresh Token** esté marcado en la aplicación. |
| Las ventas en Mercado Libre no descuentan stock | Que la URL de notificaciones esté bien pegada y el tópico **Orders** activado. |
| El plugin avisa que el sitio no usa HTTPS | Instala un certificado SSL en tu hosting antes de continuar. |
