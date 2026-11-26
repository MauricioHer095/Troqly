# Estilos de Troqly

Se cargan en este orden: primero `app.css` y después `style.css`. Así las utilidades pueden ajustar a los componentes. El chat agrega `chat.css`.

| Archivo | Contenido |
| --- | --- |
| `app.css` | Componentes propios: botones (`btn`, `btn-primario`…), campos (`campo`, `etiqueta`), tarjetas, alertas, estados, pestañas, interruptor y tablas. |
| `style.css` | Base y utilidades de Tailwind CSS v3 que usan las páginas (`flex`, `p-4`, `md:grid-cols-2`…). Reemplaza al CDN `cdn.tailwindcss.com`. |
| `chat.css` | Estilos del chat. |

## Si agregan clases nuevas de Tailwind

`style.css` solo trae las clases que ya se usan. Si una clase nueva no se ve, hay que regenerar `style.css`. Hay dos opciones:

1. Con la herramienta oficial (requiere Node.js e internet). Crea `assets/css/input.css` con `@tailwind base; @tailwind components; @tailwind utilities;` y ejecuta:

   ```bash
   npm install -D tailwindcss@3
   npx tailwindcss -i ./assets/css/input.css -o ./assets/css/style.css --content "./**/*.php,./assets/js/*.js" --minify
   ```

2. Para un cambio pequeño, escribir la regla a mano en `app.css`.
