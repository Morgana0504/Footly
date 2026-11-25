(function () {
    "use strict";

    const TITULOS = {
        success: "Operación completada",
        error: "Ha ocurrido un problema",
        warning: "Atención",
        info: "Información"
    };

    const ICONOS = {
        success: "✓",
        error: "!",
        warning: "!",
        info: "i"
    };

    let cola = Promise.resolve();

    function crearNotificacion({
        message,
        type = "info",
        title,
        confirmation = false
    }) {
        return new Promise(resolve => {
            const tipo = TITULOS[type] ? type : "info";

            const overlay = document.createElement("div");
            overlay.className = "footly-notification-overlay";

            const card = document.createElement("section");
            card.className = `footly-notification-card is-${tipo}`;
            card.setAttribute("role", confirmation ? "alertdialog" : "alert");
            card.setAttribute("aria-modal", "true");

            const icon = document.createElement("div");
            icon.className = "footly-notification-icon";
            icon.textContent = ICONOS[tipo];

            const heading = document.createElement("h2");
            heading.className = "footly-notification-title";
            heading.textContent = title || (
                confirmation ? "¿Estás seguro?" : TITULOS[tipo]
            );

            const content = document.createElement("p");
            content.className = "footly-notification-message";
            content.textContent = String(message ?? "");

            const actions = document.createElement("div");
            actions.className = "footly-notification-actions";

            const close = document.createElement("button");
            close.type = "button";
            close.className = "footly-notification-button is-primary";
            close.textContent = confirmation ? "Confirmar" : "Aceptar";

            let cancel = null;

            if (confirmation) {
                cancel = document.createElement("button");
                cancel.type = "button";
                cancel.className = "footly-notification-button is-secondary";
                cancel.textContent = "Cancelar";
                actions.appendChild(cancel);
            }

            actions.appendChild(close);

            card.append(icon, heading, content, actions);
            overlay.appendChild(card);

            let terminado = false;

            function finalizar(resultado) {
                if (terminado) return;
                terminado = true;

                document.removeEventListener("keydown", manejarTecla);
                overlay.classList.remove("is-visible");

                window.setTimeout(() => overlay.remove(), 180);

                resolve(resultado);
            }

            function manejarTecla(event) {
                if (event.key === "Escape") {
                    event.preventDefault();
                    finalizar(false);
                }

                if (event.key === "Enter" && !confirmation) {
                    event.preventDefault();
                    finalizar(true);
                }
            }

            close.addEventListener("click", () => finalizar(true));

            if (cancel) {
                cancel.addEventListener("click", () => finalizar(false));
            }

            overlay.addEventListener("click", event => {
                if (event.target === overlay && confirmation) {
                    finalizar(false);
                }
            });

            document.addEventListener("keydown", manejarTecla);

            document.body.appendChild(overlay);

            requestAnimationFrame(() => {
                overlay.classList.add("is-visible");
                close.focus();
            });
        });
    }

    function enCola(opciones) {
        const tarea = cola.then(() => crearNotificacion(opciones));

        cola = tarea.then(
            () => undefined,
            () => undefined
        );

        return tarea;
    }

    window.FootlyNotifications = {
        alert(message, type = "info", title = null) {
            return enCola({
                message,
                type,
                title,
                confirmation: false
            });
        },

        confirm(message, title = "¿Estás seguro?") {
            return enCola({
                message,
                type: "warning",
                title,
                confirmation: true
            });
        }
    };
})();
