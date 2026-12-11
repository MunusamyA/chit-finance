(function (window, document) {

    "use strict";



    var INSTANCE_COUNTER = 0;



    function GlobalSelect(select, options) {

        if (!select || select.tagName !== "SELECT") {

            throw new Error("GlobalSelect requires a select element.");

        }

        if (select._globalSelect) return select._globalSelect;



        this.select = select;

        this.options = Object.assign({

            placeholder: select.getAttribute("data-placeholder") || "Select an option",

            noResults: "No results found",
            allowCreate: false,
            createLabel: "+ Add",
            onCreate: null

        }, options || {});

        this.filtered = [];

        this.focusedIndex = -1;

        this.isOpen = false;

        // Scroll gestures must never be interpreted as an option selection.
        this._tapGesture = null;
        this._suppressFocusOpen = false;

        this.id = "global-select-" + (++INSTANCE_COUNTER);



        this.build();

        this.bind();

        this.refresh();

        select._globalSelect = this;

    }



    GlobalSelect.prototype.build = function () {

        var wrapper = document.createElement("div");

        wrapper.className = "global-select";

        wrapper.dataset.globalSelectId = this.id;



        this.select.parentNode.insertBefore(wrapper, this.select);

        wrapper.appendChild(this.select);

        this.select.classList.add("global-select-native");



        var control = document.createElement("div");

        control.className = "global-select-control";



        this.input = document.createElement("input");

        this.input.type = "text";

        this.input.className = "global-select-input";

        this.input.placeholder = this.options.placeholder;

        this.input.autocomplete = "off";

        this.input.spellcheck = false;

        this.input.setAttribute("role", "combobox");

        this.input.setAttribute("aria-autocomplete", "list");

        this.input.setAttribute("aria-expanded", "false");

        this.input.setAttribute("aria-controls", this.id + "-listbox");



        control.appendChild(this.input);

        wrapper.appendChild(control);



        this.panel = document.createElement("div");

        this.panel.className = "global-select-panel";

        this.panel.dataset.globalSelectOwner = this.id;

        this.panel.hidden = true;

        // The panel is the ONLY scrolling container. Mobile browsers must be
        // allowed to take over a swipe without any preventDefault calls.
        this.panel.style.touchAction = "pan-y";
        this.panel.style.webkitOverflowScrolling = "touch";
        this.panel.style.overflowY = "auto";
        this.panel.style.overscrollBehavior = "contain";

        this.list = document.createElement("div");

        this.list.id = this.id + "-listbox";

        this.list.className = "global-select-options";

        this.list.setAttribute("role", "listbox");
        this.list.style.touchAction = "pan-y";
        // Avoid two nested scroll areas: swipe the outer panel, not the page.
        this.list.style.overflowY = "visible";
        this.list.style.maxHeight = "none";

        this.panel.appendChild(this.list);



        // Render outside form/card containers so overflow rules can never clip it.

        document.body.appendChild(this.panel);



        this.wrapper = wrapper;

        this.control = control;

    };



    GlobalSelect.prototype.bind = function () {

        var self = this;



        this.input.addEventListener("focus", function () {

            if (self.select.disabled || self._suppressFocusOpen) return;

            self.open("");

        });



        this.input.addEventListener("click", function () {

            if (self.select.disabled) return;

            if (self.isOpen) {

                self.positionPanel();

                return;

            }

            self.open("");

        });



        this.input.addEventListener("input", function () {

            var query = self.input.value;

            var selected = self.selectedOption();

            if (!selected || query !== selected.textContent) {

                self.setNativeValue("", true);

            }

            self.input.value = query;

            self.focusedIndex = -1;

            self.open(query);

        });



        this.input.addEventListener("keydown", function (event) {

            if (event.key === "ArrowDown") {

                event.preventDefault();

                if (!self.isOpen) self.open("");

                self.move(1);

            } else if (event.key === "ArrowUp") {

                event.preventDefault();

                if (!self.isOpen) self.open("");

                self.move(-1);

            } else if (event.key === "Enter") {

                if (self.isOpen) {

                    event.preventDefault();

                    self.chooseFocused();

                }

            } else if (event.key === "Escape") {

                event.preventDefault();

                self.close(true);

            } else if (event.key === "Tab") {

                self.close(true);

            }

        });



        this.select.addEventListener("change", function () {

            self.updateInput();

            self.wrapper.classList.remove("is-invalid");

        });

        // A touch swipe may cancel pointer events, but touchmove/touchend still
        // expose real finger travel. Record both, and never cancel scrolling.
        function touchPosition(event) {
            var touch = event.changedTouches && event.changedTouches[0];
            return touch ? { x: touch.clientX, y: touch.clientY } : null;
        }

        function movedFinger(gesture, point) {
            if (!gesture || !point) return;
            if (Math.abs(point.x - gesture.startX) > 10 ||
                Math.abs(point.y - gesture.startY) > 10) {
                gesture.moved = true;
            }
        }

        this.list.addEventListener("touchstart", function (event) {
            var point = touchPosition(event);
            if (!point) return;
            self._tapGesture = {
                pointerType: "touch",
                startX: point.x,
                startY: point.y,
                startPanelScrollTop: self.panel.scrollTop,
                target: event.target.closest(".global-select-option"),
                moved: event.touches.length !== 1,
                startedAt: Date.now()
            };
        }, { passive: true });

        this.list.addEventListener("touchmove", function (event) {
            movedFinger(self._tapGesture, touchPosition(event));
        }, { passive: true });

        this.list.addEventListener("touchend", function (event) {
            movedFinger(self._tapGesture, touchPosition(event));
        }, { passive: true });

        this.list.addEventListener("touchcancel", function () {
            if (self._tapGesture) self._tapGesture.moved = true;
        }, { passive: true });

        // Stylus support (desktop mouse clicks remain unchanged).
        this.list.addEventListener("pointerdown", function (event) {
            if (event.pointerType !== "pen") return;
            self._tapGesture = {
                pointerType: "pen",
                pointerId: event.pointerId,
                startX: event.clientX,
                startY: event.clientY,
                startPanelScrollTop: self.panel.scrollTop,
                target: event.target.closest(".global-select-option"),
                moved: false,
                startedAt: Date.now()
            };
        });

        this.list.addEventListener("pointermove", function (event) {
            var gesture = self._tapGesture;
            if (!gesture || gesture.pointerType !== "pen" ||
                gesture.pointerId !== event.pointerId) return;
            movedFinger(gesture, { x: event.clientX, y: event.clientY });
        });

        this.list.addEventListener("pointercancel", function (event) {
            if (self._tapGesture && self._tapGesture.pointerType === "pen" &&
                self._tapGesture.pointerId === event.pointerId) {
                self._tapGesture.moved = true;
            }
        });

        this.panel.addEventListener("scroll", function () {
            if (self._tapGesture) self._tapGesture.moved = true;
        }, { passive: true });

        document.addEventListener("pointerdown", function (event) {

            if (!self.isOpen) return;

            if (self.wrapper.contains(event.target) || self.panel.contains(event.target)) return;

            self.close(true);

        });



        window.addEventListener("resize", function () {

            if (self.isOpen) self.positionPanel();

        });
        // Android's keyboard changes the *visual* viewport without necessarily
        // changing window.innerHeight. Keep the list above the keyboard.
        if (window.visualViewport) {
            window.visualViewport.addEventListener("resize", function () {
                if (self.isOpen) self.positionPanel();
            });
            window.visualViewport.addEventListener("scroll", function () {
                if (self.isOpen) self.positionPanel();
            });
        }



        document.addEventListener("scroll", function () {

            if (self.isOpen) self.positionPanel();

        }, true);

    };



    GlobalSelect.prototype.optionData = function () {

        return Array.prototype.map.call(this.select.options, function (option) {

            return {

                value: option.value,

                text: option.textContent,

                disabled: option.disabled

            };

        }).filter(function (option) {

            return option.value !== "";

        });

    };



    GlobalSelect.prototype.selectedOption = function () {

        var selected = this.select.options[this.select.selectedIndex];

        return selected && selected.value !== "" ? selected : null;

    };



    GlobalSelect.prototype.render = function (query) {

        var self = this;

        query = String(query || "").trim().toLowerCase();

        this.filtered = this.optionData().filter(function (option) {

            return option.text.toLowerCase().indexOf(query) !== -1;

        });

        this.list.innerHTML = "";



        if (!this.filtered.length) {
            this.createButton = null;

            // Render exactly ONE empty-state row. An enabled Add New replaces
            // the No Results message; it never appears underneath it.
            if (query && this.canCreate()) {
                var create = document.createElement("button");
                create.type = "button";
                create.className = "global-select-option global-select-create";

                var createText =
                    this.input.value.trim();

                var createLabel =
                    this.options.createLabel;

                if (
                    typeof createLabel ===
                    "function"
                ) {
                    create.textContent =
                        createLabel(
                            createText,
                            this
                        );
                } else {
                    create.textContent =
                        String(
                            createLabel ||
                            "+ Add"
                        ) +
                        ' "' +
                        createText +
                        '"';
                }

                create.style.touchAction = "pan-y";
                create.addEventListener("pointerdown", function (event) {
                    // Retain desktop focus; never block touch scrolling.
                    if (event.pointerType === "mouse") event.preventDefault();
                });
                create.addEventListener("click", function (event) {
                    if (!self.isScrollingTap(event)) self.requestCreate();
                });
                this.list.appendChild(create);
                this.createButton = create;
            } else {
                var empty = document.createElement("div");
                empty.className = "global-select-empty";
                empty.textContent = this.options.noResults;
                this.list.appendChild(empty);
            }
            return;
        }
        this.createButton = null;

        this.filtered.forEach(function (option, index) {

            var button = document.createElement("button");

            button.type = "button";

            button.className = "global-select-option";
            button.style.touchAction = "pan-y";

            button.textContent = option.text;

            button.disabled = option.disabled;

            button.setAttribute("role", "option");

            button.dataset.optionIndex = String(index);



            if (String(option.value) === String(self.select.value)) {

                button.classList.add("is-selected");

                button.setAttribute("aria-selected", "true");

            }



            button.addEventListener("pointerdown", function (event) {
                // Only preserve focus for desktop mouse interaction.
                // On touch, pointerdown must NOT select or prevent a swipe.
                if (event.pointerType === "mouse") event.preventDefault();
            });

            button.addEventListener("click", function (event) {
                if (option.disabled || !self.isOpen || self.isScrollingTap(event)) return;
                var gesture = self._tapGesture;
                var isTouchTap = self.isRecentTouchClick(event);
                // Only an actual tap on THIS option is a selection. A touch
                // ending on a different row must not select that other row.
                if (isTouchTap && gesture && gesture.target &&
                    gesture.target !== button) return;
                self.selectValue(option.value, !isTouchTap);
            });



            self.list.appendChild(button);

            option.button = button;

        });



        this.updateFocus();

    };



    GlobalSelect.prototype.isRecentTouchClick = function (event) {
        var gesture = this._tapGesture;
        if (event.pointerType === "touch" || event.pointerType === "pen") return true;
        return Boolean(gesture && Date.now() - gesture.startedAt < 1400 &&
            (gesture.pointerType === "touch" || gesture.pointerType === "pen"));
    };

    // Some Android browsers still issue a synthetic click after a scrolling
    // gesture. Reject that click based on touch coordinates AND scroll offset.
    GlobalSelect.prototype.isScrollingTap = function (event) {
        var gesture = this._tapGesture;
        if (!gesture || !this.isRecentTouchClick(event)) return false;
        return gesture.moved ||
            Math.abs(this.panel.scrollTop - gesture.startPanelScrollTop) > 1;
    };

    GlobalSelect.prototype.positionPanel = function () {
        if (!this.isOpen) return;

        var rect = this.wrapper.getBoundingClientRect();
        var viewport = window.visualViewport;
        var viewportTop = viewport ? viewport.offsetTop : 0;
        var viewportBottom = viewport ? viewportTop + viewport.height :
            (window.innerHeight || document.documentElement.clientHeight);
        var gap = 5;
        var spaceBelow = Math.max(0, viewportBottom - rect.bottom - gap - 8);
        var spaceAbove = Math.max(0, rect.top - viewportTop - gap - 8);
        var maxDesiredHeight = Math.min(320, Math.max(120, viewportBottom - viewportTop - 20));

        this.panel.style.left = Math.round(rect.left) + "px";
        this.panel.style.width = Math.round(rect.width) + "px";
        this.panel.style.maxWidth = Math.max(0, Math.round(window.innerWidth - rect.left - 8)) + "px";
        this.panel.style.bottom = "auto";

        // Allow the panel itself to scroll even when the form is inside a
        // constrained card or the soft keyboard has reduced usable space.
        var contentHeight = this.panel.scrollHeight;
        var showAbove = spaceAbove > spaceBelow &&
            Math.min(contentHeight, maxDesiredHeight) > spaceBelow;
        var space = showAbove ? spaceAbove : spaceBelow;
        this.panel.style.maxHeight = Math.max(24, Math.min(maxDesiredHeight, space)) + "px";

        if (showAbove) {
            this.panel.style.top = Math.round(rect.top - gap - this.panel.offsetHeight) + "px";
        } else {
            this.panel.style.top = Math.round(rect.bottom + gap) + "px";
        }
    };

    GlobalSelect.prototype.open = function (query) {

        if (this.select.disabled) return;



        this.isOpen = true;

        this.panel.hidden = false;

        this.wrapper.classList.add("is-open");

        this.input.setAttribute("aria-expanded", "true");

        this.focusedIndex = -1;

        this.render(query === undefined ? this.input.value : query);

        this.positionPanel();

    };



    GlobalSelect.prototype.close = function (restoreLabel) {

        this.isOpen = false;

        this.panel.hidden = true;

        this.wrapper.classList.remove("is-open");

        this.input.setAttribute("aria-expanded", "false");

        if (restoreLabel) this.updateInput();

    };



    GlobalSelect.prototype.move = function (direction) {

        if (!this.filtered.length) return;



        var attempts = 0;

        do {

            this.focusedIndex += direction;

            if (this.focusedIndex < 0) this.focusedIndex = this.filtered.length - 1;

            if (this.focusedIndex >= this.filtered.length) this.focusedIndex = 0;

            attempts += 1;

        } while (this.filtered[this.focusedIndex] && this.filtered[this.focusedIndex].disabled && attempts <= this.filtered.length);



        this.updateFocus();

    };



    GlobalSelect.prototype.updateFocus = function () {

        this.filtered.forEach(function (option, index) {

            if (!option.button) return;

            option.button.classList.toggle("is-focused", index === this.focusedIndex);

        }, this);



        var focused = this.filtered[this.focusedIndex];

        if (focused && focused.button) {

            focused.button.scrollIntoView({ block: "nearest" });

        }

    };



    GlobalSelect.prototype.chooseFocused = function () {
        var option = this.filtered[this.focusedIndex];
        if (!option && this.filtered.length === 1) option = this.filtered[0];
        if (option && !option.disabled) this.selectValue(option.value);
        else if (!this.filtered.length && this.createButton) this.requestCreate();
    };

    // Optional per-instance Add New support; unchanged behaviour elsewhere.
    GlobalSelect.prototype.canCreate = function () {
        var allowed = this.options.allowCreate;
        return !this.select.disabled &&
            (typeof allowed === "function" ? Boolean(allowed()) : Boolean(allowed));
    };

    // allowCreate: true is sufficient: the native select emits a reusable event.
    // Each page handles its own creation workflow, with server-side permission checks.
    GlobalSelect.prototype.requestCreate = function () {
        var query = this.input.value.trim();
        if (!this.isOpen || this.filtered.length || !query || !this.canCreate()) return;
        this.close(false);
        this.select.dispatchEvent(new CustomEvent("global-select:create", {
            bubbles: true,
            detail: { query: query, select: this.select, instance: this }
        }));
        // Backward-compatible optional callback for pre-existing consumers.
        if (typeof this.options.onCreate === "function") {
            this.options.onCreate(query, this);
        }
    };

    GlobalSelect.prototype.setCreateEnabled = function (enabled) {
        this.options.allowCreate = Boolean(enabled);
        if (this.isOpen) this.render(this.input.value);
        return this;
    };

    GlobalSelect.prototype.setNativeValue = function (value, dispatch) {

        var changed = String(this.select.value) !== String(value);

        this.select.value = String(value);

        if (dispatch && changed) {

            this.select.dispatchEvent(new Event("change", { bubbles: true }));

        }

    };



    GlobalSelect.prototype.selectValue = function (value, focusInput) {

        this.setNativeValue(value, true);

        this.updateInput();

        this.close(false);

        // Never invoke focus after a touch selection; on Android this reopens
        // the soft keyboard and can scroll the whole form unexpectedly.
        if (focusInput === false) {
            if (document.activeElement === this.input) this.input.blur();
        } else {
            this._suppressFocusOpen = true;
            try {
                this.input.focus();
            } finally {
                this._suppressFocusOpen = false;
            }
        }

    };



    GlobalSelect.prototype.updateInput = function () {

        var selected = this.selectedOption();

        this.input.value = selected ? selected.textContent : "";

        this.input.disabled = this.select.disabled;

        this.wrapper.classList.toggle("is-disabled", this.select.disabled);

    };



    GlobalSelect.prototype.refresh = function () {

        this.updateInput();

        if (this.isOpen) {

            this.render(this.input.value);

            this.positionPanel();

        }

        return this;

    };



    GlobalSelect.prototype.addOption = function (
        item,
        selectAfterAdd
    ) {

        if (
            !item ||
            item.value === undefined ||
            item.value === null
        ) {
            return this;
        }


        var value =
            String(
                item.value
            );


        var existing =
            Array.prototype.find.call(
                this.select.options,
                function (option) {
                    return (
                        String(
                            option.value
                        ) === value
                    );
                }
            );


        if (!existing) {

            existing =
                document.createElement(
                    "option"
                );

            existing.value =
                value;

            this.select.appendChild(
                existing
            );

        }


        existing.textContent =
            item.text == null
                ? value
                : String(
                    item.text
                );


        existing.disabled =
            Boolean(
                item.disabled
            );


        if (selectAfterAdd !== false) {
            this.selectValue(
                value
            );
        } else {
            this.refresh();
        }


        return this;

    };


    GlobalSelect.prototype.setOptions = function (items, selectedValue) {

        var placeholder = document.createElement("option");

        placeholder.value = "";

        placeholder.textContent = this.options.placeholder;



        this.select.innerHTML = "";

        this.select.appendChild(placeholder);



        (items || []).forEach(function (item) {

            var option = document.createElement("option");

            option.value = item.value;

            option.textContent = item.text;

            option.disabled = Boolean(item.disabled);

            this.select.appendChild(option);

        }, this);



        this.setNativeValue(

            selectedValue === undefined || selectedValue === null ? "" : selectedValue,

            false

        );



        return this.refresh();

    };



    GlobalSelect.prototype.focus = function () {

        this.input.focus();

    };



    function init(selector, options) {

        var select = typeof selector === "string" ? document.querySelector(selector) : selector;

        return new GlobalSelect(select, options);

    }



    window.GlobalSelect = { init: init };



    document.addEventListener("DOMContentLoaded", function () {

        Array.prototype.forEach.call(

            document.querySelectorAll("select[data-global-select]"),

            function (select) {

                init(select);

            }

        );

    });

})(window, document);
