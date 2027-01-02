Ext.namespace('MODx.grid');

/**
 * @class MODx.grid.GridBase
 * @extends Ext.grid.EditorGridPanel
 * @param {Object} config An object of configuration properties
 */
MODx.grid.GridBase = function GridBase(config = {}) {
    this.config = config;
    this._loadStore();
    this._loadColumnModel();
    this._loadMenu();

    if (config.paging) {
        const pgItms = config.showPerPage ? [`${_('per_page')}:`, {
            xtype: 'textfield',
            cls: 'x-tbar-page-size',
            value: config.pageSize || (parseInt(MODx.config.default_per_page, 10) || 20),
            listeners: {
                change: {
                    fn: this.onChangePerPage,
                    scope: this
                },
                render: {
                    fn: function(cmp) {
                        new Ext.KeyMap(cmp.getEl(), {
                            key: Ext.EventObject.ENTER,
                            fn: this.blur,
                            scope: cmp
                        });
                    },
                    scope: this
                }
            }
        }] : [];
        if (config.pagingItems) {
            for (let i = 0; i < config.pagingItems.length; i++) {
                pgItms.push(config.pagingItems[i]);
            }
        }
        Ext.applyIf(config, {
            bbar: new Ext.PagingToolbar({
                pageSize: config.pageSize || (parseInt(MODx.config.default_per_page, 10) || 20),
                store: this.getStore(),
                displayInfo: true,
                items: pgItms
            })
        });
    }
    if (config.grouping) {
        const
            titleSingular = MODx.util.Format.encodeQuotes(config.singleText || _('record')),
            titlePlural = MODx.util.Format.encodeQuotes(config.pluralText || _('records')),
            groupingConfig = {
                forceFit: true,
                scrollOffset: 0,
                groupTextTpl: `{text} ({[values.rs.length]} {[values.rs.length > 1 ? '${titlePlural}' : '${titleSingular}']})`
            };
        Ext.applyIf(config.groupingConfig, groupingConfig);
        if (Object.hasOwn(config, 'viewConfig') && Object.hasOwn(config.viewConfig, 'getRowClass')) {
            Ext.applyIf(config.groupingConfig, {
                getRowClass: config.viewConfig.getRowClass
            });
        }
        Ext.applyIf(config, {
            view: new Ext.grid.GroupingView(config.groupingConfig)
        });
    }
    if (config.tbar) {
        for (let ix = 0; ix < config.tbar.length; ix++) {
            const itm = config.tbar[ix];
            if (itm.handler && typeof (itm.handler) == 'object' && itm.handler.xtype) {
                itm.handler = this.loadWindow.createDelegate(this, [itm.handler], true);
            }
            if (!itm.scope) { itm.scope = this; }
        }
    }

    Ext.applyIf(config, {
        store: this.store,
        sm: new Ext.grid.RowSelectionModel({
            singleSelect: false
        }),
        cls: 'modx-grid',
        collapsible: true,
        disableContextMenuAction: false,
        header: false,
        loadMask: true,
        menuConfig: {
            defaultAlign: 'tl-b?',
            enableScrolling: false
        },
        paging: Boolean(config.bbar),
        showActionsColumn: true,
        stripeRows: true,
        viewConfig: {
            forceFit: true,
            enableRowBody: true,
            autoFill: true,
            showPreview: true,
            scrollOffset: 0,
            emptyText: config.emptyText || _('ext_emptymsg')
        }
    });

    if (config.showActionsColumn) {
        const
            isPercentage = function(columns) {
                for (let i = 0; i < columns.length; i++) {
                    if (columns[i].width && (columns[i].width > 1)) {
                        return false;
                    }
                }
                return true;
            },
            actionsColumnConfig = {
                id: 'modx-actions',
                menuDisabled: true,
                fixed: true,
                renderer: this.actionsColumnRenderer.bind(this)
            }
        ;

        [config, config.cm].forEach(model => {
            if (model && model.columns && Array.isArray(model.columns)) {
                let { actionsColumnWidth } = config;
                if (actionsColumnWidth === undefined) {
                    actionsColumnWidth = isPercentage(model.columns) ? 0.1 : 50 ;
                }
                actionsColumnConfig.width = actionsColumnWidth;
                model.columns.push(actionsColumnConfig);
            }
        });
    }

    MODx.grid.GridBase.superclass.constructor.call(this, config);

    this.addEvents('beforeRemoveRow', 'afterRemoveRow');

    this.on({
        click: {
            fn: this.onClickHandler,
            scope: this
        },
        rowcontextmenu: {
            fn: this._showMenu,
            scope: this
        }
    });
};
Ext.extend(MODx.grid.GridBase, Ext.grid.EditorGridPanel, {
    currentLanguage: MODx.config.cultureKey || 'en',

    windows: {},

    protectedIdentifiers: null,

    /**
     * @property {String} permissionsProviderProp Specifies which property within a record contains
     * the permissions object ('data' or 'json'). Local grids use Array stores where only the
     * data *values* are stored in a simple array (record.json); the permissions and other object
     * data must be stored in record.data. Remote stores, however, store their non-form (derived)
     * data such as permissions in record.json.
     */
    permissionsProviderProp: 'data',

    userCanEdit: false,

    userCanCreate: false,

    userCanDelete: false,

    gridMenuActions: [],

    /** @property {Object} editorCssClasses CSS classes used to mark cell-level editor availability */
    editorCssClasses: {
        disabled: 'editor-disabled',
        locked: 'locked'
    },

    /**
     * @property {Boolean} hasNestedFilters - Indicates whether the top toolbar filter(s) are nested
     * within a secondary container; they will be nested when they have labels and those labels are
     * positioned above the filter's input.
     */
    hasNestedFilters: false,

    /** @property {Boolean} userHasPermissions Whether user has permissions of any kind to manipulate the current grid's data */
    userHasPermissions: false,

    /** @property {Boolean} userHasSavePermissions Whether user has the general ability to save (to either create or edit) */
    userHasSavePermissions: false,

    showActionsMenu: null,

    // -*-*-* LOADERS *-*-*-

    _loadColumnModel: function() {
        if (this.config.columns) {
            const c = this.config.columns;
            for (let i = 0; i < c.length; i++) {
                // if specifying custom editor/renderer
                if (typeof (c[i].editor) == 'string') {
                    // eslint-disable-next-line no-eval
                    c[i].editor = eval(c[i].editor);
                }
                if (typeof (c[i].renderer) == 'string') {
                    // eslint-disable-next-line no-eval
                    c[i].renderer = eval(c[i].renderer);
                }
                if (typeof (c[i].editor) == 'object' && c[i].editor.xtype) {
                    const r = c[i].editor.renderer;
                    // if (Ext.isEmpty(c[i].editor.id)) { c[i].editor.id = Ext.id(); }
                    c[i].editor = Ext.ComponentMgr.create(c[i].editor);
                    if (r === true) {
                        if (c[i].editor && c[i].editor.store && !c[i].editor.store.isLoaded && c[i].editor.config.mode !== 'local') {
                            c[i].editor.store.load();
                            c[i].editor.store.isLoaded = true;
                        }
                        c[i].renderer = Ext.util.Format.comboRenderer(c[i].editor);
                    } else if (c[i].editor.initialConfig.xtype === 'datefield') {
                        c[i].renderer = Ext.util.Format.dateRenderer(c[i].editor.initialConfig.format || 'Y-m-d');
                    } else if (r === 'boolean') {
                        c[i].renderer = this.rendYesNo;
                    } else if (r === 'password') {
                        c[i].renderer = this.rendPassword;
                    } else if (r === 'local' && typeof (c[i].renderer) == 'string') {
                        // eslint-disable-next-line no-eval
                        c[i].renderer = eval(c[i].renderer);
                    }
                }

                /**
                 * When no renderer is provided, automatically apply the htmlEncode renderer to protect
                 * against XSS vulnerabilities. Columns that do have a renderer applied are assumed to
                 * implement their own protection.
                 */
                if (Ext.isEmpty(c[i].renderer)) {
                    c[i].renderer = Ext.util.Format.htmlEncode;
                }

                /**
                 * When the field has an editor defined, wrap the (optional) renderer with
                 * a special renderer that applies a class and tooltip to indicate the
                 * column is editable.
                 */
                if (c[i].editor) {
                    c[i].renderer = this.renderEditableColumn(c[i].renderer);
                }
            }
            this.cm = new Ext.grid.ColumnModel(c);
        }
    },

    _loadMenu: function() {
        this.menu = new Ext.menu.Menu(this.config.menuConfig);
    },

    loadWindow: function(btn, e, win, or) {
        const r = this.menu.record;
        if (!this.windows[win.xtype] || win.force) {
            Ext.applyIf(win, {
                record: win.blankValues ? {} : r,
                grid: this,
                listeners: {
                    success: {
                        fn: win.success || this.refresh,
                        scope: win.scope || this
                    }
                }
            });
            if (or) {
                Ext.apply(win, or);
            }
            this.windows[win.xtype] = Ext.ComponentMgr.create(win);
        }
        if (this.windows[win.xtype].setValues && win.blankValues !== true && r !== undefined) {
            this.windows[win.xtype].setValues(r);
        }
        this.windows[win.xtype].show(e.target);
    },

    // -*-*-* ROW EXPANDER *-*-*-

    /**
     * Returns first found expander plugin
     * @param plugins
     */
    findExpanderPlugin: function(plugins) {
        if (Ext.isObject(plugins)) {
            plugins = [plugins];
        }

        const index = Ext.each(plugins, function(item) {
            if (item.id !== undefined && item.id === 'expander') {
                return false;
            }
        });

        return plugins[index];
    },

    expandAll: function() {
        const expander = this.findExpanderPlugin(this.config.plugins);

        if (!expander) {
            return false;
        }

        const rows = this.getView().getRows();

        for (let i = 0; i < rows.length; i++) {
            expander.expandRow(rows[i]);
        }

        if (this.tools.plus !== undefined) {
            this.tools.plus.hide();
        }

        if (this.tools.minus !== undefined) {
            this.tools.minus.show();
        }

        return true;
    },

    collapseAll: function() {
        const expander = this.findExpanderPlugin(this.config.plugins);

        if (!expander) {
            return false;
        }

        const rows = this.getView().getRows();

        for (let i = 0; i < rows.length; i++) {
            expander.collapseRow(rows[i]);
        }

        if (this.tools.minus !== undefined) {
            this.tools.minus.hide();
        }

        if (this.tools.plus !== undefined) {
            this.tools.plus.show();
        }

        return true;
    },

    // -*-*-* ROW ACTIONS & MENUS *-*-*-

    _getActionsColumnTpl: function() {
        return new Ext.XTemplate('<tpl for=".">'
            + '<tpl if="actions !== null">'
            + '<ul class="x-grid-buttons">'
            + '<tpl for="actions">'
            + '<li><i class="x-grid-action icon icon-{icon:htmlEncode}" title="{text:htmlEncode}" data-action="{action:htmlEncode}"></i></li>'
            + '</tpl>'
            + '</ul>'
            + '</tpl>'
            + '</tpl>', {
            compiled: true
        });
    },

    actionsColumnRenderer: function(value, metaData, record, rowIndex, colIndex, store) {
        /*
            Note: To maintain backward compatibility for core grids that have not yet been updated
            to the new permissions checks and for extras that may extend this class in their grids,
            we check showActionsMenu for strict boolean values (which will only be set by grids using
            the new checks); otherwise showActionsMenu will be null (its default value set above),
            indicating the legacy checks are to be used.
        */
        if (this.showActionsMenu === false) {
            return;
        }
        /*
            showActionsMenu will be true if at least one user group-level permission is granted,
            excluding create/new permissions (since that is not executed by our context/actions menus).
        */
        if (this.showActionsMenu) {
            // Export is always available; only continue filtering if grid does not offer export
            if (!this.gridMenuActions.includes('export')) {
                const isProtected = record[this.permissionsProviderProp]?.isProtected || false;
                if (!this.userHasSavePermissions && isProtected) {
                    return;
                }
                const hasPermissionsProp = Object.hasOwn(record[this.permissionsProviderProp], 'permissions');
                // Checking record-level permissions
                /** @todo This block checking for 'cls' can be removed once all grids are updated */
                if (!hasPermissionsProp && Object.hasOwn(record.data, 'cls')) {
                    if (Ext.isEmpty(record.data.cls)) {
                        return;
                    }
                }
                if (hasPermissionsProp) {
                    if (
                        Ext.isEmpty(record[this.permissionsProviderProp].permissions)
                        || Object.values(record[this.permissionsProviderProp].permissions).every(permission => !permission)
                    ) {
                        return;
                    }
                }
            }
        }
        // eslint-disable-next-line prefer-spread
        const actions = this.getActions.apply(this, arguments);

        if (this.config.disableContextMenuAction !== true) {
            actions.push({
                text: _('context_menu'),
                action: 'contextMenu',
                icon: 'gear'
            });
        }
        return this._getActionsColumnTpl().apply({
            actions: actions
        });
    },

    getActions: function(value, metaData, record, rowIndex, colIndex, store) {
        return [];
    },

    /**
     * Builds the menu activated by clicking an action column icon (typically gear menu)
     * @param {*} record The selected row's record
     * @param {*} rowIndex The selected row's zero-based index
     * @param {Ext.EventObjectImpl} e The Ext extended event object
     */
    actionContextMenu: function(record, rowIndex, e) {
        this._showMenu(this, rowIndex, e);
    },

    addContextMenuItem: function(items) {
        items.forEach(menuItem => {
            if (menuItem === '-') {
                this.menu.add('-');
            } else {
                let handler = Ext.emptyFn;
                if (menuItem.handler) {
                    // eslint-disable-next-line no-eval
                    handler = eval(menuItem.handler);
                    if (handler && typeof (handler) == 'object' && handler.xtype) {
                        handler = this.loadWindow.createDelegate(this, [handler], true);
                    }
                } else {
                    handler = function(item) {
                        const
                            { options } = item,
                            { id } = this.menu.record,
                            // eslint-disable-next-line no-shadow
                            doAction = (id, options) => {
                                const
                                    action = Ext.urlEncode(options.params || { action: options.action }),
                                    query = `?${action}&id=${id}`,
                                    content = Ext.get('modx_content')
                                ;
                                if (content === null) {
                                    window.location.href = query;
                                } else {
                                    content.dom.src = query;
                                }
                            }
                        ;
                        if (options.confirm) {
                            // eslint-disable-next-line prefer-arrow-callback, func-names
                            Ext.Msg.confirm('', options.confirm, function(e) {
                                if (e === 'yes') {
                                    doAction(id, options);
                                }
                            }, this);
                        } else {
                            doAction(id, options);
                        }
                    };
                }
                this.menu.add({
                    id: menuItem.id || Ext.id(),
                    text: menuItem.text,
                    scope: menuItem.scope || this,
                    options: menuItem,
                    handler: handler
                });
            }
        });
    },

    /**
     * Based on properties set in the calling child class and the current user's
     * permissions for actions taken within that class (create, edit, delete, etc),
     * evaluates whether the actions menu trigger should appear and sets boolean value
     * on the showActionsMenu property
     * @param {String} action The permissions key to evaluate; typically keys matching
     * crud actions (create, update, delete), and/or sometimes custom ones (e.g., updateTv, etc)
     * @param {Array} permissions Optional custom list of permissions required to show actions
     *
     * @return void
     */
    setShowActionsMenu: function(action = null, permissions = []) {
        if (this.config.disableContextMenuAction === true) {
            this.showActionsMenu = false;
            return;
        }
        if (permissions.length > 0) {
            this.showActionsMenu = this.setUserHasPermissions(action, permissions);
        } else {
            const permissionsValues = [];
            this.gridMenuActions.forEach(mode => {
                mode = mode === 'duplicate' ? 'userCanCreate' : `userCan${MODx.util.Format.firstToUpperCase(mode)}`;
                const modePermission = mode === 'userCanExport' ? true : this[mode];
                if (['userCanCreate', 'userCanEdit'].includes(mode) && modePermission === true) {
                    this.userHasSavePermissions = true;
                }
                permissionsValues.push(modePermission);
            });
            this.showActionsMenu = !(permissionsValues.length === 0 || permissionsValues.every(value => value === false) === true);
        }
    },

    /**
     * Displays a row's context menu
     * @param {Object} grid The selected row's grid
     * @param {Number} rowIndex The selected row's zero-based index
     * @param {Ext.EventObjectImpl} e The Ext extended event object
     */
    _showMenu: function(grid, rowIndex, e) {
        e.stopEvent();
        e.preventDefault();
        this.menu.record = this.getStore().getAt(rowIndex).data;
        this.menu.recordIndex = rowIndex;
        if (!this.getSelectionModel().isSelected(rowIndex)) {
            this.getSelectionModel().selectRow(rowIndex);
        }
        this.menu.removeAll();
        let menu;
        if (this.getMenu) {
            menu = this.getMenu(grid, rowIndex, e);
            if (menu && menu.length && menu.length > 0) {
                this.addContextMenuItem(menu);
            }
        }
        if ((!menu || menu.length <= 0) && this.menu.record.menu) {
            this.addContextMenuItem(this.menu.record.menu);
        }
        if (this.menu.items.length > 0) {
            this.menu.showAt(e.xy);
        }
    },

    // -*-*-* PERMISSIONS HANDLING *-*-*-

    /**
     * Deprecated; renamed checkCellIsEditable. Remove in 3.1
     */
    checkEditable: function(e) {
        this.checkCellIsEditable(e);
    },

    /**
     * Disables cell editor under specified conditions
     * @param {Object} e - Ext event object containing references to grid, record, field, value, row (index), column (index), and cancel (set true to cancel edit).
     * @return {Boolean} Return false to cancel or true to commit the edit
     */
    checkCellIsEditable: function(e) {
        const permissions = e.record.data.perm || '';
        if (permissions.indexOf('edit') === -1) {
            return false;
        }
        // Grid-specific conditions
        switch (e.grid.xtype) {
            case 'modx-grid-role': {
                const
                    isAuthorityField = e.field === 'authority',
                    roleIsAssigned = e.record[this.permissionsProviderProp].isAssigned
                ;
                if (roleIsAssigned && isAuthorityField) {
                    return false;
                }
                break;
            }
            default:
        }
        return true;
    },

    /**
     * Add one or more classes to a specific Editor Grid cell, typically to indicate a level of restriction
     *
     * @param {Object} record - The row's data record
     * @param {Array} lockConditions - A set of one or more Boolean values (or ones that cast correctly to the expected Boolean value) derived from the row record or other values that indicate whether or not the subject cell should be marked as locked
     * @param {String} lockedClasses - One or more css class names
     * @param {Boolean} conditionsRequireAll - Whether all passed lockConditions need to evaluate to true to apply the locked class(es)
     */
    setEditableCellClasses: function(record, lockConditions = [], lockedClasses = '', conditionsRequireAll = true) {
        const
            userCanEditRecord = this.userCanEditRecord(record),
            lockedCSS = lockedClasses || this.editorCssClasses.locked
        ;
        let
            classes = '',
            shouldLock = false
        ;
        if (lockConditions.length > 0) {
            shouldLock = conditionsRequireAll
                ? lockConditions.every(condition => Boolean(condition) === true)
                : lockConditions.some(condition => Boolean(condition) === true)
            ;
        }
        if (!this.userCanEdit || !this.userHasRecordPermissions(record) || !userCanEditRecord) {
            classes = this.editorCssClasses.disabled;
        } else if (userCanEditRecord && shouldLock) {
            classes = lockedCSS;
        }
        return classes;
    },

    // -> User- /User Group-Level Permissions Checks for the calling "class" object

    /**
     * Assesses whether user can take the given action on an object or
     * has been granted one of a custom list of permissions
     *
     * @param {String} action Identifies the action (create, edit, delete, or custom action)
     * being evaluated. This applies to only a single object type and not to grids
     * that have mixed object types displayed (in which case a custom list of permissions
     * should be supplied to setShowActionsMenu, which in turn calls this method).
     * @param {Array} permissions The list of permissions keys to be evaluated
     * @returns {Boolean} Whether the user has permissions for this action or a set of custom set of permissions.
     */
    setUserHasPermissions: function(action, permissions) {
        const
            permissionsList = permissions.map(item => item.trim()),
            hasPermissions = action
                ? permissionsList.every(permission => MODx.perm[permission])
                : permissionsList.some(permission => MODx.perm[permission])
        ;
        if (action) {
            this[`userCan${MODx.util.Format.firstToUpperCase(action)}`] = hasPermissions;
        }
        // Conditional needed, as we only want to change userHasPermissions if true
        if (hasPermissions) {
            this.userHasPermissions = true;
        }
        return hasPermissions;
    },

    /**
     * Assigns a value to userCanEdit property based on the user's permissions;
     * used to adjust which menu items are available, whether to render links
     * to and item's editing page, and css cues across many grid classes
     *
     * @param {Array} permissions - A set of permissions keys to evaluate; note that many areas currently
     * rely on a pair of permissions (save_x and edit_x), both of which must be enabled to edit a grid item
     *
     * @return void
     */
    setUserCanEdit: function(permissions) {
        this.setUserHasPermissions('edit', permissions);
    },

    /**
     * Assigns a value to userCanCreate property based on the user's permissions;
     * used to adjust which menu items are available (namely the Duplicate item)
     * and whether to render the Create button in the grid's toolbar
     *
     * @param {Array} permissions - A set of permissions keys to evaluate; note that many areas currently
     * rely on a pair of permissions (save_x and new_x), both of which must be enabled to create/duplicate a grid item
     *
     * @return void
     */
    setUserCanCreate: function(permissions) {
        this.setUserHasPermissions('create', permissions);
    },

    /**
     * Assigns a value to userCanDelete property based on the user's permissions;
     * used to adjust which menu items are available in the context menus
     * and whether to render the Delete menu item within a grid toolbar's Batch button
     *
     * @param {Array} permissions - A set of permissions keys to evaluate
     *
     * @return void
     */
    setUserCanDelete: function(permissions) {
        this.setUserHasPermissions('delete', permissions);
    },

    // -> Record-Level Permissions Checks, for objects with specific policies

    userHasRecordPermissions: function(record) {
        const objPermissions = record[this.permissionsProviderProp].permissions;
        if (Ext.isEmpty(objPermissions)) {
            return false;
        }
        return Object.values(objPermissions).some(permission => Boolean(permission) === true);
    },

    userCanEditRecord: function(record, action = 'update') {
        const objPermissions = record[this.permissionsProviderProp].permissions;
        return !Ext.isEmpty(objPermissions) && objPermissions[action] === true;
    },

    userCanDeleteRecords: function(records) {
        return records.some(record => this.userCanDeleteRecord(record));
    },

    userCanDeleteRecord: function(record, action = 'delete') {
        const objPermissions = record[this.permissionsProviderProp].permissions;
        return !Ext.isEmpty(objPermissions) && !record[this.permissionsProviderProp].isProtected && objPermissions[action] === true;
    },

    userCanDuplicateRecord: function(record) {
        const objPermissions = record[this.permissionsProviderProp].permissions;
        return !Ext.isEmpty(objPermissions) && objPermissions.duplicate === true;
    },

    /**
     * @property {Function} recordIsProtected - Used to remove the ability to delete
     * specific record rows, regardless of permissions levels, based on a given record identifier
     *
     * @param {Number} subject - The value of the current record's identifier
     * @param {Number} protectedIdentifiers - The record identifiers to be protected (making them non-editable/deletable)
     *
     * @return {Boolean}
     */
    recordIsProtected: function(subject, protectedIdentifiers) {
        if (Ext.isEmpty(protectedIdentifiers)) {
            return false;
        }
        protectedIdentifiers = protectedIdentifiers.map(identifier => (typeof identifier === 'string' ? identifier.trim() : identifier));
        return protectedIdentifiers.includes(subject);
    },

    /**
     * @property {Function} valueIsReserved - Wraps a grid value with a real or simulated link — a trigger that appears
     * like an anchor link, usually to access a dropdown chooser or other control
     *
     * @param {Array|String} reservedValues - A set of values that can not be used for a particular object's field
     * @param {Object} value - The submitted value being tested
     *
     * @return {Boolean}
     */
    valueIsReserved: function(reservedValues, value) {
        if (!Array.isArray(reservedValues)) {
            reservedValues = reservedValues.split(',');
        }
        return reservedValues.some(reserved => reserved.toLowerCase() === value.toLowerCase());
    },

    // -*-*-* GRID FILTERING *-*-*-

    /**
     * @property {Function} findTabPanel - Recursively search ownerCts for this component's enclosing TabPanel
     *
     * @param {Object} referenceCmp - A child component of the TabPanel we're looking for
     * @return Ext.TabPanel
     */
    findTabPanel: function(referenceCmp) {
        if (!Object.hasOwn(referenceCmp, 'ownerCt')) {
            console.error('MODx.grid.GridBase::findTabPanel: This component must have an ownerCt to find its tab panel.');
            return false;
        }
        const container = referenceCmp.ownerCt,
              isTabPanel = Object.hasOwn(container, 'xtype') && container.xtype.includes('tabs')
        ;
        if (isTabPanel) {
            return container;
        }
        return this.findTabPanel(container);
    },

    /**
     * Applies a value persisted via URL (MODx.request) for use in grid and filter params. Used when multiple
     * grids make use of the same data point, but the request value should apply to only one of them.
     * (Primary use-case is in the User Group Access Permissions area.)
     *
     * @param {Number} tabPanelIndex The zero-based index of the tab panel containing this grid
     * @param {String} requestKey The data point (policy, namespace, etc)
     * @param {String} tabPanelType The panel type this grid is a child of
     * @param {Boolean} setEmptyToString - For some components, like combos, setting to null is better
     * when no value is present. Set this to true for components that prefer an empty string
     * @returns {Number|String} Decoded param value
     */
    applyRequestFilter: function(tabPanelIndex, requestKey = 'policy', tabPanelType = 'vtab', setEmptyToString = false) {
        const emptyVal = setEmptyToString ? '' : null;
        return Object.prototype.hasOwnProperty.call(MODx.request, tabPanelType)
            && parseInt(MODx.request[tabPanelType], 10) === tabPanelIndex
            && Object.prototype.hasOwnProperty.call(MODx.request, requestKey)
            ? MODx.util.url.getParamValue(requestKey)
            : emptyVal
        ;
    },

    /**
     * Filters the grid data by the passed filter component (field)
     *
     * @param {Object} cmp - The filter field's Ext.Component object
     * @param {String} param - The record index to apply the filter on;
     * may also be the general query/search field name.
     */
    applyGridFilter: function(cmp, param = 'query') {
        const filterValue = cmp.getValue(),
              store = this.getStore(),
              urlParams = {},
              tabPanel = this.findTabPanel(this),
              bottomToolbar = this.getBottomToolbar()
        ;
        let hasParentTabPanel = false,
            parentTabItems,
            activeParentTabIdx
        ;
        if (!Ext.isEmpty(filterValue)) {
            // Add param to URL when filter has a value
            urlParams[param] = filterValue;
        } else if (MODx.request[param]) {
            /*
                Maintain params in URL when already present in URL. Prevents removal of
                filter params when reloading or navigating to a URL that includes filter params.
            */
            urlParams[param] = MODx.request[param];
        } else {
            MODx.util.url.clearParam(cmp);
        }
        if (param === 'ns') {
            store.baseParams.namespace = filterValue;
        } else {
            store.baseParams[param] = filterValue;
        }
        if (tabPanel) {
            /*
                Determine if this is a vertical tab panel; if so there will also be a
                horizontal parent tab panel that needs to be accounted for
            */
            if (tabPanel.xtype === 'modx-vtabs') {
                const parentTabPanel = this.findTabPanel(tabPanel);
                if (parentTabPanel) {
                    const activeParentTab = parentTabPanel.getActiveTab();
                    hasParentTabPanel = true;
                    parentTabItems = parentTabPanel.items;
                    activeParentTabIdx = parentTabItems.indexOf(activeParentTab);
                }
            }
            const activeTab = tabPanel.getActiveTab(),
                  tabItems = tabPanel.items,
                  activeTabIdx = tabItems.indexOf(activeTab)
            ;
            // Only need to add tab index to the URL when there are multiple tabs
            if (hasParentTabPanel) {
                if (tabItems.length > 1) {
                    urlParams.vtab = activeTabIdx;
                }
                if (parentTabItems.length > 1) {
                    urlParams.tab = activeParentTabIdx;
                }
            } else if (tabItems.length > 1) {
                urlParams.tab = activeTabIdx;
            }
        }
        store.load();
        MODx.util.url.setParams(urlParams);
        if (bottomToolbar) {
            bottomToolbar.changePage(1);
        }
    },

    /**
     * @property {Function} clearGridFilters - Clears all grid filters and sets them to their default value
     *
     * @param {String|Array} items - A comma-separated list (or array) of items to be cleared. An optional default value
     * may also be specified. The expected format for each item in the list is:
     * 'filter-category', where 'filter-category' matches the Ext component's itemId and 'category' is the record index to filter on OR
     * 'filter-category:3', where '3' is the filter's default value to be applied (instead of setting to an empty value)
     *
     */
    clearGridFilters: function(items) {
        const store = this.getStore(),
              bottomToolbar = this.getBottomToolbar(),
              data = Array.isArray(items) ? items : items.split(',')
        ;
        data.forEach(item => {
            const itemData = item.replace(/\s+/g, '').split(':'),
                  itemId = itemData[0],
                  itemDefaultVal = itemData.length === 2 ? itemData[1] : null,
                  cmp = this.getFilterComponent(itemId),
                  cmpParam = MODx.util.url.getParamNameFromCmp(cmp),
                  isCombo = cmp?.xtype?.includes('combo')
            ;
            if (isCombo) {
                if (itemDefaultVal === '') {
                    cmp.setValue(null);
                } else {
                    cmp.setValue(itemDefaultVal);
                }
            } else {
                cmp.setValue('');
            }
            if (!Ext.isEmpty(itemDefaultVal)) {
                const paramsList = Object.keys(cmp.baseParams);
                paramsList.forEach(param => {
                    switch (param) {
                        case 'namespace':
                            cmp.baseParams[param] = 'core';
                            break;
                        case 'topic':
                            cmp.baseParams[param] = 'default';
                            break;
                        // no default
                    }
                });
            }
            if (isCombo) {
                if (cmp.mode !== 'local') {
                    cmp.getStore().load();
                }
            }
            store.baseParams[cmpParam] = itemDefaultVal;
        });
        store.load();
        MODx.util.url.clearAllParams();
        if (bottomToolbar) {
            bottomToolbar.changePage(1);
        }
    },

    /**
     * @property {Function} getFilterComponent - Gets a filter component from the top toolbar by its itemId
     *
     * @param {String} filterId - The Ext itemId of the filter component to fetch
     * @return {Ext.Component}
     */
    getFilterComponent: function(filterId) {
        const topToolbar = this.getTopToolbar(),
              cmp = this.hasNestedFilters && filterId !== 'filter-query'
                  ? topToolbar.find('itemId', `${filterId}-container`)[0].getComponent(filterId)
                  : topToolbar.getComponent(filterId)
        ;
        if (typeof cmp !== 'undefined') {
            return cmp;
        }
        console.error(`getFilterComponent: The filter component with itemId '${filterId}' could not be retrieved.`);
    },

    /**
     * @property {Function} refreshFilterOptions - Used to syncronize a filter's store options to those available in its target grid
     *
     * @param {Array} filterData - An array of objects containing info needed to refresh each filter
     * @param {Boolean} clearDependentParams - If true, will clear values of dependentParams specified in the filterData
     */
    refreshFilterOptions: function(filterData = [], clearDependentParams = true) {
        if (filterData.length > 0) {
            filterData.forEach(data => {
                const filter = this.getFilterComponent(data.filterId);
                if (filter && !filter.disabled) {
                    const store = filter.getStore();
                    filter.setValue('');
                    if (store) {
                        if (Object.hasOwn(data, 'dependentParams')) {
                            const dependentParams = Array.isArray(data.dependentParams)
                                ? data.dependentParams
                                : data.dependentParams.split(',')
                                ;
                            dependentParams.forEach(param => {
                                if (clearDependentParams && Object.hasOwn(store.baseParams, param)) {
                                    store.baseParams[param] = '';
                                }
                            });
                        }
                        store.load();
                    }
                }
            });
            this.refresh();
        }
    },

    /**
     * @property {Function} updateDependentFilter - Reloads a related filter's store based on the current filter's selected item
     *
     * @param {String} filterId - The Ext id of the filter to update
     * @param {String} paramKey - Filter baseParams property
     * @param {Mixed} paramValue - Filter baseParams value for the paramKey
     * @param {Boolean} clearValue - Set true to clear filter's selected value
     */
    updateDependentFilter: function(filterId, paramKey, paramValue, clearValue = false) {
        const filter = this.getFilterComponent(filterId),
              filterStore = filter && !filter.disabled ? filter.getStore() : null
        ;
        if (filterStore && typeof paramKey == 'string') {
            if (clearValue) {
                filter.setValue('');
            }
            filterStore.baseParams[paramKey] = paramValue;
            filterStore.load();
        }
    },

    // -*-*-* RENDERERS & ENCODING *-*-*-

    renderEditableColumn: function(renderer) {
        return function(value, metaData, record, rowIndex, colIndex, store) {
            if (renderer) {
                if (typeof renderer.fn === 'function') {
                    const scope = (renderer.scope) ? renderer.scope : false;
                    renderer = renderer.fn.bind(scope);
                }
                if (typeof renderer === 'function') {
                    value = renderer(value, metaData, record, rowIndex, colIndex, store);
                }
            }
            metaData.css = ['x-editable-column', metaData.css || ''].join(' ');

            return value;
        };
    },

    /**
     * @property {Function} renderLink - Wraps a grid value with a real or simulated link — a trigger that appears
     * like an anchor link, usually to access a dropdown chooser or other control
     *
     * @param {String} content - The value being wrapped
     * @param {Object} attributes - Html attributes to add to the link's tag
     * @param {Boolean} isSimulated - Indicates whether the link is real (anchor tag) or not (simulated)
     * @param {String} isSimulatedTag - The html tag name to wrap the content with
     *
     * @return {String}
     */
    renderLink: function(content, attributes = {}, isSimulated = false, isSimulatedTag = 'span') {
        const
            tag = isSimulated ? isSimulatedTag : 'a',
            classes = isSimulated ? 'x-grid-link simulated-link' : 'x-grid-link',
            el = new Ext.Element(document.createElement(tag))
        ;
        el.addClass(classes);
        // Add default title if none given in attributes
        if (!Object.hasOwn(attributes, 'title')) {
            attributes.title = _('edit');
        }
        Object.entries(attributes).forEach(([attr, value]) => {
            el.dom[attr] = value;
        });
        el.dom.innerHTML = Ext.util.Format.htmlEncode(content);
        return el.dom.outerHTML;
    },

    rendYesNo: function(v, metaData) {
        if (v === 1 || v === '1') { v = true; }
        if (v === 0 || v === '0') { v = false; }
        switch (v) {
            case true:
            case 'true':
            case 1:
                metaData.css += ' green';
                return _('yes');
            case false:
            case 'false':
            case '':
            case 0:
                metaData.css += ' red';
                return _('no');
            // no default
        }
    },

    rendPassword: function(v) {
        let z = '';
        for (let i = 0; i < v.length; i++) {
            z = `${z}*`;
        }
        return z;
    },

    /**
     * @todo Implement encodeURIComponent to fix issues with passing particluar
     * chars via URL (e.g., # [pound/hash] used in color values, etc.)
     */
    encode: function() {
        const p = this.getStore().getRange(),
              rs = {};
        for (let i = 0; i < p.length; i++) {
            rs[p[i].data[this.config.primaryKey || 'id']] = p[i].data;
        }
        return Ext.encode(rs);
    },

    /**
     * @property {Function} getLinkTemplate - Adds a link on a grid column's value based on the passed params.
     * Usage of this method is necessary for grouping grids, where usage of renderers on its column model
     * interfere with the grouping functionality.
     *
     * @param {String} controllerPath - The initial part of the URL query indicating the controller action
     * @param {String} displayValueIndex - The data index used as the link's text
     * @param {Object} options - Additional URL query parameters (linkParams) and attributes for the link's anchor tag
     * @return {Ext.Template}
     */
    getLinkTemplate: function(controllerPath, displayValueIndex, options = {}) {
        /*
            linkParams, if given, should be an array of objects in the following format:
            [{ key: 'paramKey', valueIndex: 'paramValue' }, ...{}]
        */
        Ext.applyIf(options, {
            linkParams: [],
            linkClass: 'x-grid-link',
            linkTitle: _('edit'),
            linkTarget: '_blank'
        });
        let params = '';
        controllerPath = controllerPath.indexOf('?a=') === 0 ? controllerPath : `?a=${controllerPath}`;
        if (options.linkParams.length > 0) {
            params = [];
            options.linkParams.forEach(param => {
                params.push(`${param.key}={${param.valueIndex}}`);
            });
            params = `&${params.join('&')}`;
        }
        return new Ext.Template(
            `<tpl><a href="${controllerPath}${params}" class="${options.linkClass}" title="${options.linkTitle}" target="${options.linkTarget}">{${displayValueIndex}:htmlEncode}</a></tpl>`,
            { compiled: true }
        );
    },

    // -*-*-* CONFIG & COMPONENT BUILDERS *-*-*-

    /**
     * Gets the view configuration for grids having row-specific editing permissions
     * @param {Boolean} hasBulkActions Whether the grid has a bulk actions option
     * (uses the checkbox selection model to select multiple rows)
     * @param {Boolean} hasObjectLevelPermissions Whether individual rows might have
     * differing permissions, based on the specific object they represent
     * @param {Boolean} markActiveRows Whether classes should be added for objects
     * whose records that can be activated or deactivated (e.g., Form Customization, Users, etc.)
     * @returns {Object} The complete view config
     */
    getViewConfig: function(hasBulkActions = true, hasObjectLevelPermissions = true, markActiveRows = false) {
        return {
            forceFit: true,
            scrollOffset: 0,
            enableRowBody: true,
            showPreview: true,
            getRowClass: function(record, index, rowParams, store) {
                const
                    canDeleteRecord = this.grid.userCanDeleteRecord(record),
                    rowClasses = []
                ;
                // Initial class required for grids utilizing the row expander
                if (this.cm && Object.hasOwn(this.cm.config[0], 'expandRow')) {
                    rowClasses.push('x-grid3-row-collapsed');
                }
                /*
                    Objects whose records can be activated/deactivated do not depend upon
                    permission to delete; 'visible' prop is used in Form Customization grids,
                    'active' in others
                */
                if (markActiveRows && (Object.hasOwn(record.data, 'active') || Object.hasOwn(record.data, 'visible'))) {
                    const activeClass = record.data.active || record.data.visible ? 'grid-row-active' : 'grid-row-inactive';
                    rowClasses.push(activeClass);
                }
                // Early return if no deletion restrictions are in effect
                if (hasObjectLevelPermissions && canDeleteRecord) {
                    return rowClasses.length ? rowClasses.join(' ') : '' ;
                }
                // Add various classes marking a row as protected
                if (hasBulkActions && !canDeleteRecord && !markActiveRows) {
                    rowClasses.push('disable-selection');
                }
                if (record[this.grid.permissionsProviderProp].isProtected) {
                    rowClasses.push('modx-protected-row');
                }
                return rowClasses.length ? rowClasses.join(' ') : '' ;
            }
        };
    },

    /**
     * Builds the top toolbar's create/add button
     * @param {String} objectType Identifier for object being worked with
     * @param {String|Object} createHandler The name of the handler method or an object containing
     * a custom configuration (typically a form window config used to create a new record)
     * @param {String|Boolean} createPermission Name of the grid property that specifies whether the
     * current user has necessary permissions to create new records. Set to true|false to override.
     * @param {String} textKeyOverride Overrides the postfix for the button's text Lexicon key. Use when alternate
     * terminology for a create action is desired (e.g., when you want a button to read "Add Namespace" versus the
     * default of "Create Namespace."
     * @param {Object} handlerOverrides Optional overrides for the button handler (e.g., for extending classes
     * that need to pass custom window config options). Note that window config overrides must be passed via
     * a "windowConfig" object, i.e., { windowConfig: { someProp: 'someValue', ... } }.
     * @returns {Object} An Ext button config object
     */
    getCreateButton: function(objectType, createHandler = 'create', createPermission = 'userCanCreate', textKeyOverride = '', handlerOverrides = {}) {
        const
            handler = typeof createHandler === 'string'
                ? this[createHandler]
                : createHandler,
            keyOverride = !Ext.isEmpty(textKeyOverride) ? textKeyOverride : 'create',
            hasHandlerOverrides = Object.keys(handlerOverrides).length > 0,
            text = _(`${objectType.toLowerCase()}_${keyOverride}`) || _('create')
        ;
        return {
            text: text,
            cls: 'primary-button',
            handler: hasHandlerOverrides && typeof handler === 'function' ? handler.bind(this, handlerOverrides) : handler,
            scope: this,
            listeners: {
                /*
                    Note that because this method is typically called from a grid's
                    tbar config object, the permissions properties are not yet available;
                    thus it is important that the Create permission be assessed within the
                    button's render (or later) event, as is done below.
                 */
                render: {
                    fn: function(btn) {
                        const hasPermission = typeof createPermission === 'boolean'
                            ? createPermission
                            : this[createPermission]
                        ;
                        if (!hasPermission) {
                            btn.hide();
                        }
                    },
                    scope: this
                }
            }
        };
    },

    /**
     * Builds the top toolbar's bulk actions button, containing a menu of various actions
     * (typically only contains a delete action)
     * @param {String} objectType Identifier for object being worked with
     * @param {String} deleteAction Processor path for the removal action
     * @param {String} pkType Specifies the object's primary key type (int or string)
     * @param  {...any} moreActions Additional button identifiers or config objects
     * to add to the bulk actions menu
     * @returns {Object} The complete bulk actions config
     */
    getBulkActionsButton: function(objectType, deleteAction, pkType = 'int', ...moreActions) {
        const
            menuItems = [],
            additionalMenuItems = [],
            hasMoreActions = moreActions.length > 0
        ;
        if (hasMoreActions) {
            /** @var standardButtons Button configs for actions that are used in select grids, such as the Users and Form Customization (Sets) grids */
            const standardButtons = {
                activate: {
                    text: _('selected_activate'),
                    itemId: 'modx-bulk-menu-opt-activate',
                    handler: this.activateSelected,
                    scope: this
                },
                deactivate: {
                    text: _('selected_deactivate'),
                    itemId: 'modx-bulk-menu-opt-deactivate',
                    handler: this.deactivateSelected,
                    scope: this
                }
            };
            moreActions.forEach(action => {
                if (typeof action === 'string') {
                    const key = action.toLowerCase();
                    if (Object.hasOwn(standardButtons, key)) {
                        additionalMenuItems.push(standardButtons[key]);
                    }
                }
            });
            menuItems.push(...additionalMenuItems);
            menuItems.push('-');
        }
        menuItems.push({
            text: _('selected_remove'),
            itemId: 'modx-bulk-menu-opt-remove',
            handler: this.removeSelected.createDelegate(this, [objectType, deleteAction, pkType]),
            scope: this
        });
        return {
            text: _('bulk_actions'),
            menu: menuItems,
            listeners: {
                render: {
                    fn: function(btn) {
                        if (
                            (!this.userCanDelete && !hasMoreActions)
                            || (!this.userCanDelete && !this.userCanEdit && hasMoreActions)
                        ) {
                            btn.hide();
                        }
                    },
                    scope: this
                },
                click: {
                    fn: function(btn) {
                        const
                            removableItems = this.getRemovableItemsFromSelection(pkType),
                            menuOptRemove = btn.menu.getComponent('modx-bulk-menu-opt-remove')
                        ;
                        if (removableItems.length === 0) {
                            menuOptRemove.disable();
                        } else {
                            menuOptRemove.enable();
                        }
                        if (hasMoreActions) {
                            const selections = this.getSelectionModel().getSelections();
                            additionalMenuItems.forEach(item => {
                                const itemCmp = btn.menu.getComponent(item.itemId);
                                if (selections.length === 0) {
                                    itemCmp.disable();
                                } else {
                                    itemCmp.enable();
                                }
                            });
                        }
                    },
                    scope: this
                }
            }
        };
    },

    /**
     * @property {Function} getQueryFilterField - Creates the query field component configuration
     *
     * @param {String} filterSpec - Optional, specifies a unique itemId and current request value to avoid conflicts when
     * multiple query fields are present in the same view (e.g., when multiple tabs have a grid with a query filter).
     * Format = 'id:value'
     * @param {String} implementation - Optional, an identifier used to assign grid-specific behavior
     * @return {Object}
     */
    getQueryFilterField: function(filterSpec = 'filter-query', implementation = 'default') {
        let queryValue = '';
        const
            filterSpecs = filterSpec.split(':'),
            filterId = filterSpecs[0].trim()
        ;
        if (filterSpecs.length === 2) {
            // eslint-disable-next-line prefer-destructuring
            queryValue = filterSpecs[1];
        } else {
            queryValue = MODx.request.query ? MODx.util.url.decodeParamValue(MODx.request.query) : '';
        }
        return {
            xtype: 'textfield',
            itemId: filterId,
            emptyText: _('search'),
            value: queryValue,
            cls: 'filter-query',
            listeners: {
                change: {
                    fn: function(cmp, newValue, oldValue) {
                        this.applyGridFilter(cmp);
                        const usergroupTree = Ext.getCmp('modx-tree-usergroup');
                        if (implementation === 'user-group-users' && usergroupTree) {
                            /*
                                When the user group users grid is shown in the primary ACLs panel,
                                having the user groups tree along with a corresponding grid, the
                                group id must be fetched from the tree
                            */
                            const selectedNode = usergroupTree.getSelectionModel().getSelectedNode(),
                                  groupId = MODx.util.tree.getGroupIdFromNode(selectedNode)
                            ;
                            MODx.util.url.setParams({ group: groupId });
                        }
                    },
                    scope: this
                },
                afterrender: {
                    fn: function(cmp) {
                        if (MODx.request.query) {
                            this.applyGridFilter(cmp);
                        }
                    },
                    scope: this
                },
                render: {
                    fn: function(cmp) {
                        new Ext.KeyMap(cmp.getEl(), {
                            key: Ext.EventObject.ENTER,
                            fn: this.blur,
                            scope: cmp
                        });
                    },
                    scope: this
                }
            }
        };
    },

    /**
     * @property {Function} getClearFiltersButton - Creates the clear filter button component configuration
     *
     * @param {String} filters - A comma-separated list of filter component ids (itemId) specifying those that should be cleared
     * @param {String} dependentFilterResets - Optional, specification for reset of dependent filter stores to their pre-filtered state
     * in the following format: 'filterItemId:relatedBaseParam, [filterItemId:relatedBaseParam,] ...'
     * @return {Object}
     */
    getClearFiltersButton: function(filters = 'filter-query', dependentFilterResets = null) {
        if (Ext.isEmpty(filters)) {
            console.error('MODx.grid.Grid::getClearFiltersButton: There was a problem creating the Clear Filter button because the supplied filters list is invalid.');
            return {};
        }
        const config = {
            text: _('filter_clear'),
            itemId: 'filter-clear',
            listeners: {
                click: {
                    fn: function(cmp) {
                        if (cmp.dependentResets) {
                            const resets = cmp.dependentResets.split(',');
                            resets.forEach(reset => {
                                const [filterId, filterDataIndex] = reset.split(':').map(item => item.trim());
                                this.updateDependentFilter(filterId, filterDataIndex, '', true);
                            });
                        }
                        this.clearGridFilters(filters);
                    },
                    scope: this
                },
                mouseout: {
                    fn: function(evt) {
                        this.removeClass('x-btn-focus');
                    }
                }
            }
        };
        if (dependentFilterResets) {
            config.dependentResets = dependentFilterResets;
        }
        return config;
    },

    editorYesNo: function(record = {}) {
        Ext.applyIf(record, {
            store: new Ext.data.SimpleStore({
                fields: ['d', 'v'],
                data: [[_('yes'), true], [_('no'), false]]
            }),
            displayField: 'd',
            valueField: 'v',
            mode: 'local',
            triggerAction: 'all',
            editable: false,
            selectOnFocus: false
        });
        return new Ext.form.ComboBox(record);
    },

    // -*-*-* ACTION HANDLING *-*-*-

    /**
     * @deprecated Remove once all grids with bulk deletion capability have been converted
     */
    getSelectedAsList: function() {
        const sels = this.getSelectionModel().getSelections();
        if (sels.length <= 0) { return false; }

        let cs = '';
        for (let i = 0; i < sels.length; i++) {
            cs += `,${sels[i].data[this.config.primaryKey || 'id']}`;
        }

        if (cs[0] === ',') {
            cs = cs.substr(1);
        }
        return cs;
    },

    /**
     * @property {Function} getRemovableItemsFromSelection - Prunes protected items from the current
     * selection list before submitting for deletion, or for setting the state of the 'Delete Selected'
     * menu item
     *
     * @param {String} itemIdType - The data type of the value being inspected (either string or integer)
     *
     * @return {Array}
     */
    getRemovableItemsFromSelection: function(itemIdType = 'int') {
        const selections = this.getSelectionModel().getSelections(),
              pk = this.config.primaryKey || 'id',
              removableItems = []
        ;
        if (selections.length <= 0) {
            return [];
        }
        selections.forEach(record => {
            const deletableRecord = record[this.permissionsProviderProp].permissions.delete;
            if (!record[this.permissionsProviderProp].isProtected && deletableRecord) {
                const item = itemIdType === 'string' ? record.data[pk] : parseInt(record.data[pk], 10);
                removableItems.push(item);
            }
        });
        return removableItems;
    },

    /**
     * Performs the removal of one or more items selected
     *
     * @param {String} gridName The object identifier (e.g., 'source', 'context', etc)
     * @param {String} removeAction The remove processor to call
     * @param {String} pkType Indicates the primary key data type (string or int)
     */
    removeSelected: function(gridName, removeAction, pkType = 'int') {
        const removableSelections = this.getRemovableItemsFromSelection(pkType);
        let
            modalText,
            actionKey
        ;
        if (removableSelections.length === 0) {
            return false;
        }
        if (removableSelections.length === 1) {
            modalText = _(`${gridName}_remove_confirm`, { name: removableSelections[0] }) || _('confirm_remove');
        } else {
            modalText = _(`${gridName}_remove_multiple_confirm`) || _('confirm_remove_multiple');
        }
        switch (gridName) {
            case 'policy_template':
                actionKey = 'templates';
                break;
            default:
                actionKey = gridName.endsWith('y')
                    ? `${gridName.substring(0, gridName.length - 1)}ies`
                    : `${gridName}s`
                ;
        }
        MODx.msg.confirm({
            title: _('selected_remove'),
            text: modalText,
            url: this.config.url,
            params: {
                action: removeAction,
                [actionKey]: removableSelections.join(',')
            },
            listeners: {
                success: {
                    fn: function(response) {
                        this.getSelectionModel().clearSelections(true);
                        this.refresh();
                        this.fireEvent('afterRemoveRow', { ...response, itemsRemoved: removableSelections });
                    },
                    scope: this
                }
            }
        });
        return true;
    },

    confirm: function(type, text) {
        const
            p = { action: type },
            k = this.config.primaryKey || 'id'
        ;
        p[k] = this.menu.record[k];

        MODx.msg.confirm({
            title: _(type),
            text: _(text) || _('confirm_remove'),
            url: this.config.url,
            params: p,
            listeners: {
                success: { fn: this.refresh, scope: this }
            }
        });
    },

    remove: function(text, action) {
        if (this.destroying) {
            return MODx.grid.GridBase.superclass.remove.apply(this, arguments);
        }
        const
            { record } = this.menu,
            saveParams = this.config.saveParams || {},
            primaryKey = this.config.primaryKey || 'id'
        ;
        text = text || 'confirm_remove';
        Ext.apply(saveParams, { action: action || 'remove' });
        saveParams[primaryKey] = record[primaryKey];

        if (this.fireEvent('beforeRemoveRow', record)) {
            MODx.msg.confirm({
                title: _('warning'),
                text: _(text, record),
                url: this.config.url,
                params: saveParams,
                listeners: {
                    success: {
                        fn: function() {
                            this.removeActiveRow(record);
                        },
                        scope: this
                    }
                }
            });
        }
    },

    removeActiveRow: function(record) {
        if (this.fireEvent('afterRemoveRow', record)) {
            const selection = this.getSelectionModel().getSelected();
            this.getStore().remove(selection);
        }
    },

    refresh: function() {
        this.getStore().reload();
    },

    // -*-*-* EVENT HANDLERS *-*-*-

    onClickHandler: function(e) {
        const target = e.getTarget();
        if (!target.classList.contains('x-grid-action')) {
            return;
        }
        if (!target.dataset.action) {
            return;
        }
        let actionHandler = `action${target.dataset.action.charAt(0).toUpperCase()}${target.dataset.action.slice(1)}`;

        if (!this[actionHandler] || (typeof this[actionHandler] !== 'function')) {
            actionHandler = target.dataset.action;
            if (!this[actionHandler] || (typeof this[actionHandler] !== 'function')) {
                return;
            }
        }
        const
            record = this.getSelectionModel().getSelected(),
            recordIndex = this.store.indexOf(record)
        ;
        this.menu.record = record.data;
        this[actionHandler](record, recordIndex, e);
    },

    onChangePerPage: function(field, newValue) {
        if (Ext.isEmpty(newValue)) {
            return false;
        }
        newValue = parseInt(newValue, 10);
        this.getBottomToolbar().pageSize = newValue;
        this.store.load({
            params: {
                start: 0,
                limit: newValue
            }
        });
    }

});

MODx.grid.Grid = function(config = {}) {
    Ext.applyIf(config, {
        cm: this.cm,
        autoHeight: true,
        preventRender: true,
        preventSaveRefresh: true,
        showPerPage: true,
        stateful: false,
        groupingConfig: {
            enableGroupingMenu: true
        }
    });

    MODx.grid.Grid.superclass.constructor.call(this, config);
    this.addEvents('afterAutoSave');
    if (this.autosave) {
        this.on('afterAutoSave', this.onAfterAutoSave, this);
    }
    if (!config.preventRender) {
        this.render();
    }
    this.on({
        render: {
            fn: function() {
                const topToolbar = this.getTopToolbar();
                if (topToolbar && topToolbar.initialConfig.cls && topToolbar.initialConfig.cls === 'has-nested-filters') {
                    this.hasNestedFilters = true;
                }
            },
            scope: this
        }
    });
    if (config.autosave) {
        this.on('afteredit', this.saveRecord, this);
    }

    if (config.paging && config.grouping) {
        this.getBottomToolbar().bind(this.store);
    }

    if (!config.paging && !Object.hasOwn(config, 'pageSize')) {
        config.pageSize = 0;
    }
    this.getStore().load({
        params: {
            start: config.pageStart || 0,
            limit: Object.hasOwn(config, 'pageSize') ? config.pageSize : (parseInt(MODx.config.default_per_page, 10) || 20)
        }
    });
    this.getStore().on('exception', this.onStoreException, this);
    this.config = config;
};
Ext.extend(MODx.grid.Grid, MODx.grid.GridBase, {

    permissionsProviderProp: 'json',

    _loadStore: function() {
        if (this.config.grouping) {
            this.store = new Ext.data.GroupingStore({
                url: this.config.url,
                baseParams: this.config.baseParams || { action: this.config.action || 'getList' },
                reader: new Ext.data.JsonReader({
                    totalProperty: 'total',
                    root: 'results',
                    fields: this.config.fields
                }),
                sortInfo: {
                    field: this.config.sortBy || 'id',
                    direction: this.config.sortDir || 'ASC'
                },
                remoteSort: this.config.remoteSort || false,
                remoteGroup: this.config.remoteGroup || false,
                groupField: this.config.groupBy || 'name',
                groupDir: this.config.groupDir || 'ASC',
                storeId: this.config.storeId || Ext.id(),
                autoDestroy: true,
                listeners: {
                    beforeload: function(store, options) {
                        const changedGroupDir = store.groupField === store.sortInfo.field && store.groupDir !== store.sortInfo.direction;
                        if (changedGroupDir) {
                            store.groupDir = store.sortInfo.direction;
                            store.baseParams.groupDir = store.sortInfo.direction;
                        }
                    },
                    load: function(store, records, options) {
                        const cmp = Ext.getCmp('modx-content');
                        if (cmp) {
                            cmp.doLayout();
                        }
                    },
                    groupchange: {
                        fn: function(store, groupField) {
                            store.groupDir = this.config.groupDir || 'ASC';
                            store.baseParams.groupDir = store.groupDir;
                            store.sortInfo.direction = this.config.sortDir || 'ASC';
                            store.load();
                        },
                        scope: this
                    }
                }
            });
        } else {
            this.store = new Ext.data.JsonStore({
                url: this.config.url,
                baseParams: this.config.baseParams || { action: this.config.action || 'getList' },
                fields: this.config.fields,
                root: 'results',
                totalProperty: 'total',
                remoteSort: this.config.remoteSort || false,
                storeId: this.config.storeId || Ext.id(),
                autoDestroy: true,
                listeners: {
                    load: function() {
                        const cmp = Ext.getCmp('modx-content');
                        if (cmp) {
                            cmp.doLayout();
                        }
                    }
                }
            });
        }
    },

    onStoreException: function(dataProxy, type, action, options, response) {
        const responseStatusCode = response.status || 'Unknown',
              responseStatusText = !Ext.isEmpty(response.statusText) ? `(${response.statusText})` : ''
        ;
        let output = '',
            msg = ''
        ;
        if (Ext.isEmpty(response.responseText)) {
            // When php display_error is off, responseText will likely be empty and only general status info will be available
            output = responseStatusCode !== 200 ? `<div class="error-status-info">${responseStatusCode} ${responseStatusText}</div>` : '';
        } else {
            // When php display_error is on OR the error is caught and explicity sent from the MODx class triggering the error, responseText should contain error text or possibly an object containing message text
            try {
                const responseText = Ext.decode(response.responseText);
                // In what scenario will responseText be an object with a message property?
                if (responseText && responseText.message) {
                    output = responseText.message;
                }
            } catch (e) {
                output = response.responseText;
            }
        }
        if (output) {
            if (MODx.config.debug > 0) {
                output = MODx.util.safeHtml(output, '<table><tbody><tr><th><td><div><i><em><b><strong>', 'class,colspan,rowspan');
                msg = _('error_grid_get_content_toscreen', {
                    message: `<pre><code>${output}</code></pre>`
                });
            } else {
                msg = _('error_grid_get_content_tolog');
                output = Ext.util.Format.stripTags(output).replaceAll('&gt;', '>').replaceAll('&lt;', '<');
                console.error(output);
            }
        } else {
            // With some scenarios, such as when php display_errors = 1 and MODx system setting debug = 0 (reporting off), the reponseText will be empty and the status will be 200
            msg = _('error_grid_get_content_no_msg');
        }
        this.getView().emptyText = `<div class="error-with-icon">${msg}</div>`;
        this.getView().refresh(false);
    },

    /**
     * Executes auto save of the row after edits are complete and optional success callback
     * @param {Ext.Event} e Extended event data including:
     * * column
     * * row
     * * field (name)
     * * grid (full grid object)
     * * record (full Ext record object including store, data, json, etc.)
     * * originalValue
     * * value (current)
     */
    saveRecord: function(e) {
        e.record.data.menu = null;
        const p = this.config.saveParams || {};
        Ext.apply(e.record.data, p);
        const
            data = Ext.util.JSON.encode(e.record.data),
            url = this.config.saveUrl || (this.config.url || this.config.connector)
        ;
        MODx.Ajax.request({
            url: url,
            params: {
                action: this.config.save_action || 'updateFromGrid',
                data: data
            },
            listeners: {
                success: {
                    fn: function(response) {
                        if (this.config.save_callback) {
                            Ext.callback(this.config.save_callback, this.config.scope || this, [response]);
                        }
                        e.record.commit();
                        if (!this.config.preventSaveRefresh) {
                            const gridRefresh = new Ext.util.DelayedTask(() => this.refresh());
                            gridRefresh.delay(200);
                        }
                        const
                            /** @var {Object} eventData Plucking only the needed event props to forward in the post-save event */
                            eventData = { field: e.field, originalValue: e.originalValue, value: e.value },
                            responseData = { ...response, eventData }
                        ;
                        this.fireEvent('afterAutoSave', responseData);
                    },
                    scope: this
                },
                failure: {
                    fn: function(response) {
                        e.record.reject();
                        this.fireEvent('afterAutoSave', response);
                    },
                    scope: this
                }
            }
        });
    },

    /**
     * Method executed after a record has been edited/saved inline from within the grid
     *
     * @param {Object} response - The processor save response object. See modConnectorResponse::outputContent (PHP)
     */
    onAfterAutoSave: function(response) {
        if (!response.success && response.message === '') {
            let msg = '';
            if (response.data.length) {
                // We get some data for specific field(s) error but not regular error message
                Ext.each(response.data, function(data, index, list) {
                    msg += (msg !== '' ? '<br>' : '') + data.msg;
                }, this);
            }
            if (Ext.isEmpty(msg)) {
                // Still no valid message so far, let's use some fallback
                msg = this.autosaveErrorMsg || _('error');
            }
            MODx.msg.alert(_('error'), msg);
        }
    },

    encodeModified: function() {
        const p = this.getStore().getModifiedRecords(),
              rs = {}
        ;
        for (let i = 0; i < p.length; i++) {
            rs[p[i].data[this.config.primaryKey || 'id']] = p[i].data;
        }
        return Ext.encode(rs);
    },

    makeUrl: function() {
        if (Array.isArray(this.config.urlFilters) && this.config.urlFilters.length > 0) {
            const s = this.getStore(),
                  p = {
                      a: MODx.request.a
                  };
            if (MODx.request.id) {
                p.id = MODx.request.id;
            }
            if (MODx.request.key) {
                p.key = MODx.request.key;
            }
            for (let i = 0; i < this.config.urlFilters.length; ++i) {
                if (Object.hasOwn(s.baseParams, this.config.urlFilters[i]) && s.baseParams[this.config.urlFilters[i]]) {
                    if (this.config.urlFilters[i] === 'namespace') {
                        p.ns = s.baseParams[this.config.urlFilters[i]];
                    } else {
                        p[this.config.urlFilters[i]] = s.baseParams[this.config.urlFilters[i]];
                    }
                }
            }
            return Ext.urlAppend(MODx.config.manager_url, Ext.urlEncode(p).replace(/%2F/g, '/'));
        }
    },

    replaceState: function() {
        if (typeof window.history.replaceState !== 'undefined'
            && Array.isArray(this.config.urlFilters)
            && this.config.urlFilters.length > 0
        ) {
            window.history.replaceState(this.getStore().baseParams, document.title, this.makeUrl());
        }
    },

    /**
     * Builds the standard "Creator" column model object. This column displays for
     * objects that have built-in system values as well as values installed/entered
     * by Extras and/or Users
     * @param {String} objectType Identifier for object being worked with
     * @returns {Object} The configuration for the "Creator" column
     */
    getCreatorColumnConfig: function(objectType) {
        return {
            header: _('grid_column_creator_header'),
            dataIndex: 'creator',
            id: `modx-${objectType}--creator`,
            width: 70,
            align: 'center',
            tooltip: _('grid_column_creator_description'),
            menuDisabled: true
        };
    },

    /**
     * Get the request value for a grid's category filtering. Derives whether the category param is to be applied to a
     * grid and its category filter based on the existence of the tab param in the GET request. Needed where the same
     * category processor is used for different purposes within the same editing panel (notably the Template and TV panels).
     */
    getCategoryFilterValue: () => {
        if (typeof MODx.request.tab === 'undefined' || typeof MODx.request.category === 'undefined') {
            return null;
        }
        return Math.abs(parseInt(MODx.request.category, 10));
    }
});

/*
    Local Grid, used by:
    - FC Profile Set Fields, Regions, and TVs grids (3)
    - Element Properties grid
    - Element Sources grid
    - Source Properties
    - Source Access Permissions
    - Resource, Resource Groups (security) grid
    - User, Access Permissions (user-groups)
    - Dashboard Widget, Dashboards grid (modx-grid-dashboard-widget-dashboards)
    - Dashboards (modx-grid-dashboard-widget-placements)
*/
MODx.grid.LocalGrid = function(config = {}) {
    Ext.applyIf(config, {
        title: '',
        enableColumnMove: true,
        groupingConfig: {
            hideGroupedColumn: config.hideGroupedColumn
        }
    });
    MODx.grid.LocalGrid.superclass.constructor.call(this, config);
};

Ext.extend(MODx.grid.LocalGrid, MODx.grid.GridBase, {

    _loadStore: function() {
        if (this.config.grouping) {
            this.store = new Ext.data.GroupingStore({
                data: this.config.data || [],
                reader: new Ext.data.ArrayReader({}, this.config.fields || []),
                sortInfo: this.config.sortInfo || {
                    field: this.config.sortBy || 'name',
                    direction: this.config.sortDir || 'ASC'
                },
                groupField: this.config.groupBy || 'name'
            });
        } else {
            this.store = new Ext.data.SimpleStore({
                fields: this.config.fields,
                data: this.config.data || []
            });
        }
        return this.store;
    },

    /**
     * @override
     */
    remove: function(config) {
        if (this.destroying) {
            return MODx.grid.LocalGrid.superclass.remove.apply(this, arguments);
        }
        const r = this.getSelectionModel().getSelected();
        if (this.fireEvent('beforeRemoveRow', r)) {
            Ext.Msg.confirm(config.title || '', config.text || '', function(e) {
                if (e === 'yes') {
                    this.getStore().remove(r);
                    this.fireEvent('afterRemoveRow', r);
                }
            }, this);
        }
    },

    /**
     * @override
     * @todo Implement encodeURIComponent to fix issues with passing particluar
     * chars via URL (e.g., # [pound/hash] used in color values, etc.)
     */
    encode: function() {
        const s = this.getStore(),
              ct = s.getCount(),
              rs = this.config.encodeByPk ? {} : [];
        let r;
        for (let j = 0; j < ct; j++) {
            r = s.getAt(j).data;
            r.menu = null;
            r.permissions = null;
            if (this.config.encodeAssoc) {
                rs[r[this.config.encodeByPk || 'id']] = r;
            } else {
                rs.push(r);
            }
        }

        return Ext.encode(rs);
    }
});
Ext.reg('grid-local', MODx.grid.LocalGrid);
Ext.reg('modx-grid-local', MODx.grid.LocalGrid);

/* grid extensions */
/*!
 * Ext JS Library 3.4.0
 * Copyright(c) 2006-2011 Sencha Inc.
 * licensing@sencha.com
 * http://www.sencha.com/license
 */
Ext.ns('Ext.ux.grid');

/**
 * @class Ext.ux.grid.RowExpander
 * @extends Ext.util.Observable
 * Plugin (ptype = 'rowexpander') that adds the ability to have a Column in a grid which enables
 * a second row body which expands/contracts.  The expand/contract behavior is configurable to react
 * on clicking of the column, double click of the row, and/or hitting enter while a row is selected.
 *
 * @ptype rowexpander
 */
Ext.ux.grid.RowExpander = Ext.extend(Ext.util.Observable, {
    /**
     * @cfg {Boolean} expandOnEnter
     * <tt>true</tt> to toggle selected row(s) between expanded/collapsed when the enter
     * key is pressed (defaults to <tt>true</tt>).
     */
    expandOnEnter: true,
    /**
     * @cfg {Boolean} expandOnDblClick
     * <tt>true</tt> to toggle a row between expanded/collapsed when double clicked
     * (defaults to <tt>true</tt>).
     */
    expandOnDblClick: true,

    header: '',
    width: 25,
    sortable: false,
    fixed: true,
    hideable: false,
    menuDisabled: true,
    dataIndex: '',
    id: 'expander',
    lazyRender: true,
    enableCaching: true,

    constructor: function(config) {
        Ext.apply(this, config);

        this.addEvents({
            /**
             * @event beforeexpand
             * Fires before the row expands. Have the listener return false to prevent the row from expanding.
             * @param {Object} this RowExpander object.
             * @param {Object} Ext.data.Record Record for the selected row.
             * @param {Object} body body element for the secondary row.
             * @param {Number} rowIndex The current row index.
             */
            beforeexpand: true,
            /**
             * @event expand
             * Fires after the row expands.
             * @param {Object} this RowExpander object.
             * @param {Object} Ext.data.Record Record for the selected row.
             * @param {Object} body body element for the secondary row.
             * @param {Number} rowIndex The current row index.
             */
            expand: true,
            /**
             * @event beforecollapse
             * Fires before the row collapses. Have the listener return false to prevent the row from collapsing.
             * @param {Object} this RowExpander object.
             * @param {Object} Ext.data.Record Record for the selected row.
             * @param {Object} body body element for the secondary row.
             * @param {Number} rowIndex The current row index.
             */
            beforecollapse: true,
            /**
             * @event collapse
             * Fires after the row collapses.
             * @param {Object} this RowExpander object.
             * @param {Object} Ext.data.Record Record for the selected row.
             * @param {Object} body body element for the secondary row.
             * @param {Number} rowIndex The current row index.
             */
            collapse: true
        });

        Ext.ux.grid.RowExpander.superclass.constructor.call(this);

        if (this.tpl) {
            if (typeof this.tpl == 'string') {
                this.tpl = new Ext.Template(this.tpl);
            }
            this.tpl.compile();
        }

        this.state = {};
        this.bodyContent = {};
    },

    getRowClass: function(record, rowIndex, p, ds) {
        p.cols -= 1;
        let content = this.bodyContent[record.id];
        if (!content && !this.lazyRender) {
            content = this.getBodyContent(record, rowIndex);
        }
        if (content) {
            p.body = content;
        }
        return this.state[record.id] ? 'x-grid3-row-expanded' : 'x-grid3-row-collapsed';
    },

    init: function(grid) {
        this.grid = grid;

        const view = grid.getView();
        view.getRowClass = this.getRowClass.createDelegate(this);

        view.enableRowBody = true;

        grid.on('render', this.onRender, this);
        grid.on('destroy', this.onDestroy, this);
    },

    // @private
    onRender: function() {
        const
            { grid } = this,
            { mainBody } = grid.getView()
        ;
        mainBody.on('mousedown', this.onMouseDown, this, { delegate: '.x-grid3-row-expander' });
        if (this.expandOnEnter) {
            this.keyNav = new Ext.KeyNav(this.grid.getGridEl(), {
                enter: this.onEnter,
                scope: this
            });
        }
        if (this.expandOnDblClick) {
            grid.on('rowdblclick', this.onRowDblClick, this);
        }
    },

    // @private
    onDestroy: function() {
        if (this.keyNav) {
            this.keyNav.disable();
            delete this.keyNav;
        }
        /*
         * A majority of the time, the plugin will be destroyed along with the grid,
         * which means the mainBody won't be available. On the off chance that the plugin
         * isn't destroyed with the grid, take care of removing the listener.
         */
        const { mainBody } = this.grid.getView();
        if (mainBody) {
            mainBody.un('mousedown', this.onMouseDown, this);
        }
    },
    // @private
    onRowDblClick: function(grid, rowIdx, e) {
        this.toggleRow(rowIdx);
    },

    onEnter: function(e) {
        const g = this.grid,
              sm = g.getSelectionModel(),
              sels = sm.getSelections();
        for (let i = 0, len = sels.length; i < len; i++) {
            const rowIdx = g.getStore().indexOf(sels[i]);
            this.toggleRow(rowIdx);
        }
    },

    getBodyContent: function(record, index) {
        if (!this.enableCaching) {
            return this.tpl.apply(record.data);
        }
        let content = this.bodyContent[record.id];
        if (!content) {
            content = this.tpl.apply(record.data);
            this.bodyContent[record.id] = content;
        }
        return content;
    },

    onMouseDown: function(e, t) {
        e.stopEvent();
        const row = e.getTarget('.x-grid3-row');
        this.toggleRow(row);
    },

    renderer: function(v, p, record) {
        p.cellAttr = 'rowspan="2"';
        return '<div class="x-grid3-row-expander">&#160;</div>';
    },

    beforeExpand: function(record, body, rowIndex) {
        if (this.fireEvent('beforeexpand', this, record, body, rowIndex) !== false) {
            if (this.tpl && this.lazyRender) {
                body.innerHTML = this.getBodyContent(record, rowIndex);
            }
            return true;
        }
        return false;
    },

    toggleRow: function(row) {
        if (typeof row == 'number') {
            row = this.grid.view.getRow(row);
        }
        this[Ext.fly(row).hasClass('x-grid3-row-collapsed') ? 'expandRow' : 'collapseRow'](row);
    },

    expandRow: function(row) {
        if (typeof row == 'number') {
            row = this.grid.view.getRow(row);
        }
        const record = this.grid.store.getAt(row.rowIndex),
              body = Ext.DomQuery.selectNode('tr:nth(2) div.x-grid3-row-body', row);
        if (this.beforeExpand(record, body, row.rowIndex)) {
            this.state[record.id] = true;
            Ext.fly(row).replaceClass('x-grid3-row-collapsed', 'x-grid3-row-expanded');
            this.fireEvent('expand', this, record, body, row.rowIndex);
        }
    },

    collapseRow: function(row) {
        if (typeof row == 'number') {
            row = this.grid.view.getRow(row);
        }
        const record = this.grid.store.getAt(row.rowIndex),
              body = Ext.fly(row).child('tr:nth(1) div.x-grid3-row-body', true);
        if (this.fireEvent('beforecollapse', this, record, body, row.rowIndex) !== false) {
            this.state[record.id] = false;
            Ext.fly(row).replaceClass('x-grid3-row-expanded', 'x-grid3-row-collapsed');
            this.fireEvent('collapse', this, record, body, row.rowIndex);
        }
    }
});

Ext.preg('rowexpander', Ext.ux.grid.RowExpander);

// backwards compat
Ext.grid.RowExpander = Ext.ux.grid.RowExpander;

Ext.ns('Ext.ux.grid');

Ext.ux.grid.CheckColumn = function(a) {
    Ext.apply(this, a);
    if (!this.id) {
        this.id = Ext.id();
    }
    this.renderer = this.renderer.createDelegate(this);
};
Ext.ux.grid.CheckColumn.prototype = {
    init: function(b) {
        this.grid = b;
        this.grid.on('render', function() {
            const a = this.grid.getView();
            a.mainBody.on('mousedown', this.onMouseDown, this);
        }, this);
        this.grid.on('destroy', this.onDestroy, this);
    },
    onMouseDown: function(e, t) {
        this.grid.fireEvent('rowclick');
        if (t.className && t.className.indexOf(`x-grid3-cc-${this.id}`) !== -1) {
            e.stopEvent();
            const a = this.grid.getView().findRowIndex(t),
                  b = this.grid.store.getAt(a),
                  sv = b.data[this.dataIndex];
            b.set(this.dataIndex, !sv);
            this.grid.fireEvent('afteredit', {
                grid: this.grid,
                record: b,
                field: this.dataIndex,
                originalValue: sv,
                value: b.data[this.dataIndex],
                cancel: false
            });
        }
    },
    renderer: function(v, p, a) {
        p.css += ' x-grid3-check-col-td';
        return `<div class="x-grid3-check-col${v ? '-on' : ''} x-grid3-cc-${this.id}">&#160;</div>`;
    },
    onDestroy: function() {
        const { mainBody } = this.grid.getView();
        if (mainBody) {
            mainBody.un('mousedown', this.onMouseDown, this);
        }
    }
};
Ext.preg('checkcolumn', Ext.ux.grid.CheckColumn);
Ext.grid.CheckColumn = Ext.ux.grid.CheckColumn;

Ext.grid.PropertyColumnModel = function(a, b) {
    const
        g = Ext.grid,
        f = Ext.form
    ;
    this.grid = a;
    g.PropertyColumnModel.superclass.constructor.call(this, [
        {
            header: this.nameText,
            width: 50,
            sortable: true,
            dataIndex: 'name',
            id: 'name',
            menuDisabled: true
        },
        {
            header: this.valueText,
            width: 50,
            resizable: false,
            dataIndex: 'value',
            id: 'value',
            menuDisabled: true
        }
    ]);
    this.store = b;
    const c = new f.Field({
        autoCreate: {
            tag: 'select',
            children: [
                { tag: 'option', value: 'true', html: 'true' },
                { tag: 'option', value: 'false', html: 'false' }
            ]
        },
        getValue: function() {
            // eslint-disable-next-line eqeqeq
            return this.el.dom.value == 'true';
        }
    });
    this.editors = {
        date: new g.GridEditor(new f.DateField({ selectOnFocus: true })),
        string: new g.GridEditor(new f.TextField({ selectOnFocus: true })),
        number: new g.GridEditor(new f.NumberField({ selectOnFocus: true, style: 'text-align:left;' })),
        boolean: new g.GridEditor(c)
    };
    this.renderCellDelegate = this.renderCell.createDelegate(this);
    this.renderPropDelegate = this.renderProp.createDelegate(this);
};
Ext.extend(Ext.grid.PropertyColumnModel, Ext.grid.ColumnModel, {
    nameText: 'Name',
    valueText: 'Value',
    dateFormat: 'm/j/Y',
    renderDate: function(a) {
        return a.dateFormat(this.dateFormat);
    },
    renderBool: function(a) {
        return a ? 'true' : 'false';
    },
    isCellEditable: function(a, b) {
        // eslint-disable-next-line eqeqeq
        return a == 1;
    },
    getRenderer: function(a) {
        // eslint-disable-next-line eqeqeq
        return a == 1 ? this.renderCellDelegate : this.renderPropDelegate;
    },
    renderProp: function(v) {
        return this.getPropertyName(v);
    },
    renderCell: function(a) {
        let b = a;
        if (Ext.isDate(a)) {
            b = this.renderDate(a);
        } else if (typeof a == 'boolean') {
            b = this.renderBool(a);
        }
        return Ext.util.Format.htmlEncode(b);
    },
    getPropertyName: function(a) {
        const b = this.grid.propertyNames;
        return b && b[a] ? b[a] : a;
    },
    getCellEditor: function(a, b) {
        const
            p = this.store.getProperty(b),
            n = p.data.name,
            val = p.data.value
        ;
        if (this.grid.customEditors[n]) {
            return this.grid.customEditors[n];
        }
        if (Ext.isDate(val)) {
            return this.editors.date;
        }
        if (typeof val == 'number') {
            return this.editors.number;
        }
        if (typeof val == 'boolean') {
            return this.editors.boolean;
        }
        return this.editors.string;
    },
    destroy: function() {
        Ext.grid.PropertyColumnModel.superclass.destroy.call(this);
        // eslint-disable-next-line guard-for-in, no-restricted-syntax
        for (const a in this.editors) {
            Ext.destroy(a);
        }
    }
});

/**
 * MODx JSON Grid
 * Local grid with inline editing, it converts the grid value from/to JSON and submits the JSON in a hidden field.
 * The grid could be sorted by drag & drop, new values could be added with a button and each row could be deleted.
 *
 * It could be configured with the fieldConfig property, containing an array of field configs:
 *
 * fieldConfig: [{
 *    name: 'whatever', // required, name 'id' is reserved and can't be used
 *    width: 100, // defaults to 100
 *    xtype: 'textfield', // defaults to textfield
 *    allowBlank: true, // defaults to true
 *    header: _('whatever') // defaults to the lexicon entry of name value of the current field config
 * }];
 *
 * If there is no fieldConfig property set, the following default fieldConfig is used:
 *
 * [{name: 'key'}, {name: 'value'}]
 */
MODx.grid.JsonGrid = function(config = {}) {
    this.ident = config.ident || `jsongrid-mecitem${Ext.id()}`;
    this.hiddenField = new Ext.form.TextArea({
        name: config.hiddenName || config.name,
        hidden: true
    });
    this.fieldConfig = config.fieldConfig || [{ name: 'key' }, { name: 'value' }];
    this.fieldConfig.push({ name: 'id', hidden: true });
    this.fieldColumns = [];
    this.fieldNames = [];
    Ext.each(this.fieldConfig, function(el) {
        this.fieldNames.push(el.name);
        this.fieldColumns.push({
            header: el.header || _(el.name),
            dataIndex: el.name,
            editable: true,
            menuDisabled: true,
            hidden: el.hidden || false,
            editor: {
                xtype: el.xtype || 'textfield',
                allowBlank: el.allowBlank || true,
                enableKeyEvents: true,
                fieldname: el.name,
                listeners: {
                    change: {
                        fn: this.saveValue,
                        scope: this
                    },
                    keyup: {
                        fn: function(sb) {
                            const record = this.getSelectionModel().getSelected();
                            if (record) {
                                record.set(sb.fieldname, sb.el.dom.value);
                                this.saveValue();
                            }
                        },
                        scope: this
                    }
                }
            },
            renderer: function(value, metadata) {
                metadata.css += 'x-editable-column ';
                return value;
            },
            width: el.width || 100
        });
    }, this);
    Ext.applyIf(config, {
        id: `${this.ident}-json-grid`,
        fields: this.fieldNames,
        autoHeight: true,
        store: new Ext.data.JsonStore({
            fields: this.fieldNames,
            data: this.loadValue(config.value)
        }),
        enableDragDrop: true,
        ddGroup: `${this.ident}-json-grid-dd`,
        labelStyle: 'position: absolute',
        columns: this.fieldColumns,
        disableContextMenuAction: true,
        tbar: ['->', {
            text: `<i class="icon icon-plus"></i> ${_('add')}`,
            cls: 'primary-button',
            handler: this.addElement,
            scope: this
        }],
        listeners: {
            render: {
                fn: this.renderListener,
                scope: this
            }
        }
    });
    MODx.grid.JsonGrid.superclass.constructor.call(this, config);
};
Ext.extend(MODx.grid.JsonGrid, MODx.grid.LocalGrid, {
    getMenu: function() {
        const menu = [];
        menu.push({
            text: _('remove'),
            handler: this.removeElement
        });
        return menu;
    },

    /**
     * @override
     */
    getActions: function() {
        return [{
            action: 'removeElement',
            icon: 'trash-o',
            text: _('remove')
        }];
    },

    addElement: function() {
        const ds = this.getStore(),
              row = {};
        Ext.each(this.fieldNames, function(fieldname) {
            row[fieldname] = '';
        });
        row.id = this.getStore().getCount();
        // eslint-disable-next-line new-cap
        this.getStore().insert(this.getStore().getCount(), new ds.recordType(row));
        this.getView().refresh();
        this.getSelectionModel().selectRow(0);
    },

    removeElement: function() {
        Ext.Msg.confirm(_('remove') || '', _('confirm_remove') || '', function(e) {
            if (e === 'yes') {
                const ds = this.getStore(),
                      rows = this.getSelectionModel().getSelections();
                if (!rows.length) {
                    return false;
                }
                for (let i = 0; i < rows.length; i++) {
                    const
                        { id } = rows[i],
                        index = ds.findBy(function(record) {
                            if (record.id === id) {
                                return true;
                            }
                        })
                    ;
                    ds.removeAt(index);
                }
                this.getView().refresh();
                this.saveValue();
            }
        }, this);
    },

    renderListener: function(grid) {
        // eslint-disable-next-line no-new
        new Ext.dd.DropTarget(grid.container, {
            copy: false,
            ddGroup: `${this.ident}-json-grid-dd`,
            notifyDrop: function(dd, e, data) {
                const ds = grid.store,
                      sm = grid.getSelectionModel(),
                      rows = sm.getSelections(),

                      dragData = dd.getDragData(e);
                if (dragData) {
                    const cindex = dragData.rowIndex;
                    if (typeof (cindex) !== 'undefined') {
                        for (let i = 0; i < rows.length; i++) {
                            ds.remove(ds.getById(rows[i].id));
                        }
                        ds.insert(cindex, data.selections);
                        sm.clearSelections();
                    }
                }
                grid.getView().refresh();
                grid.saveValue();
            }
        });
        this.add(this.hiddenField);
        this.saveValue();
    },

    loadValue: function(value) {
        value = Ext.util.JSON.decode(value);
        if (value && Array.isArray(value)) {
            Ext.each(value, function(record, idx) {
                value[idx].id = idx;
            });
        } else {
            value = [];
        }
        return value;
    },

    saveValue: function() {
        const value = [];
        Ext.each(this.getStore().getRange(), function(record) {
            const row = {};
            Ext.each(this.fieldNames, function(fieldname) {
                if (fieldname !== 'id') {
                    row[fieldname] = record.data[fieldname];
                }
            });
            value.push(row);
        }, this);
        this.hiddenField.setValue(Ext.util.JSON.encode(value));
    }
});
Ext.reg('grid-json', MODx.grid.JsonGrid);
Ext.reg('modx-grid-json', MODx.grid.JsonGrid);
