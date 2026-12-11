(function (window, document) {
    "use strict";

    var host = null;
    var dialog = null;
    var active = null;


    function createHost() {

        if (!document.body) {
            return false;
        }


        host = document.getElementById(
            "appModalHost"
        );


        if (!host) {

            host = document.createElement(
                "div"
            );

            host.id = "appModalHost";
            host.className = "app-modal-host";
            host.hidden = true;

            host.setAttribute(
                "aria-hidden",
                "true"
            );


            dialog = document.createElement(
                "div"
            );

            dialog.id = "appModalDialog";
            dialog.className = "app-modal-dialog";
            dialog.tabIndex = -1;

            dialog.setAttribute(
                "role",
                "dialog"
            );

            dialog.setAttribute(
                "aria-modal",
                "true"
            );


            host.appendChild(
                dialog
            );

            document.body.appendChild(
                host
            );

        } else {

            dialog = document.getElementById(
                "appModalDialog"
            );


            if (!dialog) {

                dialog = document.createElement(
                    "div"
                );

                dialog.id = "appModalDialog";
                dialog.className = "app-modal-dialog";
                dialog.tabIndex = -1;

                dialog.setAttribute(
                    "role",
                    "dialog"
                );

                dialog.setAttribute(
                    "aria-modal",
                    "true"
                );

                host.appendChild(
                    dialog
                );

            }

        }


        if (
            host.parentNode !== document.body
        ) {
            document.body.appendChild(
                host
            );
        }


        return true;
    }


    function ensureHost() {

        if (
            host &&
            dialog &&
            document.body &&
            document.body.contains(host)
        ) {
            return true;
        }


        return createHost();
    }


    function getFocusableElements(root) {

        if (!root) {
            return [];
        }


        return Array.prototype.slice.call(
            root.querySelectorAll(
                [
                    "a[href]",
                    "button:not([disabled])",
                    "input:not([type='hidden']):not([disabled])",
                    "select:not([disabled])",
                    "textarea:not([disabled])",
                    "[tabindex]:not([tabindex='-1'])"
                ].join(",")
            )
        ).filter(
            function (element) {
                return !element.hidden;
            }
        );
    }


    function firstFocusable(root) {

        if (!root) {
            return null;
        }


        return (
            root.querySelector(
                "[autofocus]"
            ) ||
            getFocusableElements(root)[0] ||
            null
        );
    }


    function restoreContent(state) {

        if (
            !state ||
            !state.content ||
            !state.parent
        ) {
            return;
        }


        if (
            state.nextSibling &&
            state.nextSibling.parentNode ===
                state.parent
        ) {

            state.parent.insertBefore(
                state.content,
                state.nextSibling
            );

        } else {

            state.parent.appendChild(
                state.content
            );
        }


        if (state.wasHiddenClass) {
            state.content.classList.add(
                "hidden"
            );
        }


        if (state.wasHiddenAttribute) {
            state.content.setAttribute(
                "hidden",
                ""
            );
        }
    }


    function close(reason) {

        if (
            !ensureHost() ||
            !active
        ) {
            return false;
        }


        var state = active;

        active = null;


        host.classList.remove(
            "open"
        );

        host.hidden = true;

        host.setAttribute(
            "aria-hidden",
            "true"
        );


        document.body.classList.remove(
            "modal-open"
        );


        dialog.removeAttribute(
            "data-size"
        );


        restoreContent(state);


        if (
            state.restoreFocus &&
            typeof state.restoreFocus.focus ===
                "function"
        ) {

            try {

                state.restoreFocus.focus({
                    preventScroll: true
                });

            } catch (error) {

                state.restoreFocus.focus();
            }
        }


        if (
            typeof state.onClose ===
            "function"
        ) {
            state.onClose(
                reason || "close"
            );
        }


        window.dispatchEvent(
            new CustomEvent(
                "app:modal-closed",
                {
                    detail: {
                        reason:
                            reason || "close"
                    }
                }
            )
        );


        return true;
    }


    function open(content, options) {

        options = options || {};


        if (!ensureHost()) {
            return false;
        }


        if (
            typeof content === "string"
        ) {
            content = document.querySelector(
                content
            );
        }


        if (
            !content ||
            content.nodeType !== 1
        ) {
            return false;
        }


        if (active) {
            close("replace");
        }


        var parent = content.parentNode;


        if (!parent) {
            return false;
        }


        active = {
            content: content,
            parent: parent,
            nextSibling: content.nextSibling,
            wasHiddenClass:
                content.classList.contains(
                    "hidden"
                ),
            wasHiddenAttribute:
                content.hasAttribute(
                    "hidden"
                ),
            restoreFocus:
                options.restoreFocus === false
                    ? null
                    : document.activeElement,
            onClose:
                typeof options.onClose ===
                    "function"
                    ? options.onClose
                    : null,
            closeOnBackdrop:
                options.closeOnBackdrop !== false,
            closeOnEscape:
                options.closeOnEscape !== false
        };


        content.classList.remove(
            "hidden"
        );

        content.removeAttribute(
            "hidden"
        );


        dialog.innerHTML = "";

        dialog.dataset.size = String(
            options.size || "md"
        );

        dialog.appendChild(
            content
        );


        host.hidden = false;

        host.setAttribute(
            "aria-hidden",
            "false"
        );

        host.classList.add(
            "open"
        );

        document.body.classList.add(
            "modal-open"
        );


        window.requestAnimationFrame(
            function () {

                var focusTarget =
                    options.focusSelector
                        ? content.querySelector(
                            options.focusSelector
                        )
                        : firstFocusable(
                            content
                        );


                if (
                    focusTarget &&
                    typeof focusTarget.focus ===
                        "function"
                ) {
                    focusTarget.focus();
                } else {
                    dialog.focus();
                }
            }
        );


        window.dispatchEvent(
            new CustomEvent(
                "app:modal-opened",
                {
                    detail: {
                        size:
                            dialog.dataset.size
                    }
                }
            )
        );


        return true;
    }


    function isOpen() {

        return Boolean(
            active &&
            host &&
            !host.hidden
        );
    }


    document.addEventListener(
        "click",
        function (event) {

            if (!active) {
                return;
            }


            var target = event.target;

            var closeButton =
                target && target.closest
                    ? target.closest(
                        "[data-modal-close]"
                    )
                    : null;


            if (closeButton) {

                event.preventDefault();

                close("button");

                return;
            }


            if (
                event.target === host &&
                active.closeOnBackdrop
            ) {
                close("backdrop");
            }
        }
    );


    document.addEventListener(
        "keydown",
        function (event) {

            if (!active) {
                return;
            }


            if (
                event.key === "Escape" &&
                active.closeOnEscape
            ) {

                event.preventDefault();

                close("escape");

                return;
            }


            if (event.key !== "Tab") {
                return;
            }


            var focusable =
                getFocusableElements(
                    dialog
                );


            if (!focusable.length) {

                event.preventDefault();

                dialog.focus();

                return;
            }


            var first = focusable[0];

            var last =
                focusable[
                    focusable.length - 1
                ];


            if (
                event.shiftKey &&
                document.activeElement === first
            ) {

                event.preventDefault();

                last.focus();

                return;
            }


            if (
                !event.shiftKey &&
                document.activeElement === last
            ) {

                event.preventDefault();

                first.focus();
            }
        }
    );


    window.AppModal = {
        open: open,
        close: close,
        isOpen: isOpen
    };


    if (
        document.readyState === "loading"
    ) {

        document.addEventListener(
            "DOMContentLoaded",
            ensureHost,
            {
                once: true
            }
        );

    } else {

        ensureHost();
    }

})(window, document);
