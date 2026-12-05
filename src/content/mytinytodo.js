/*
    This file is a part of myTinyTodo.
    (C) Copyright 2009-2010,2020-2026 Max Pozdeev <maxpozdeev@gmail.com>
    Licensed under the GNU GPL version 2 or any later. See file COPYRIGHT for details.
*/

(function(){

"use strict";

var taskList = new Array();
var filter = { compl:0, search:'', due:'' };
var sortOrder; //save task order before dragging
var searchTimer;
var flag = {
    needAuth: false,
    isLogged: false,
    tagsChanged: true,
    readOnly: false,
    foreignUser: false,  // true if not a list owner
    accessMode: 'owner', // owner, create, read
    canManageList: true,
    canCreateTasks: true,
    canSelectTasks: true,
    editFormChanged: false,
    firstLoad: true,
    dontChangeHistoryOnce: false,
    showTagsFromAllLists: false,
    showAllTagsInEditor: false,
    selTasksTagsChanged: false,
    selTasksTagsMenuReopening: false,
    notePreviewSeq: 0
};
var taskCnt = { total:0, totalOnPage:0, past: 0, today:0, soon:0 };
const tabLists = {
    _lists: {},
    _length: 0,
    _order: [],
    _alltasks: {},
    lastTime: 0,
    clear() {
        this._lists = {};
        this._length = 0;
        this._order = [];
        this._alltasks = { id:-1, showCompl:0, sort:103, name:mtt.lang.get('alltasks') };
    },
    length() {
        return this._length;
    },
    exists(id) {
        return (this._lists[id] || id == -1) ? true : false;
    },
    add(list) {
        if (!('nameText' in list)) list.nameText = dehtml(list.name);
        this._lists[list.id] = list;
        this._length++;
        this._order.push(list.id);
    },
    replace(list) {
        if (!('nameText' in list)) list.nameText = dehtml(list.name);
        this._lists[list.id] = list;
    },
    get(id) {
        return (id == -1) ? this._alltasks : this._lists[id];
    },
    getAll() {
        const r = [];
        for (const id of this._order) {
            r.push(this._lists[id]);
        };
        return r;
    },
    lastVisibleId() {
        let lastVisible = null;
        for (const list of tabLists.getAll()) {
            if (!list.hidden)
                lastVisible = list.id;
        }
        return lastVisible;
    },
    updateOrder() {
        const order = $("#lists ul").sortable("toArray", { attribute: "data-id" });
        this._order = order;
        return order;
    }
};
var curList = 0;
var tagsList = [];
var selTasksTagsList = [];
var pagination = {
  limit: 20,
  page: 1,
  totalPages: 1
};
const searchOptions = {
    title: true,
    note: true,
    tags: false,
    asInt() {
        return (this.title?1:0) | (this.note?2:0) | (this.tags?4:0);
    },
    save() {
        setLocalStorageItem('searchOptions', this.asInt());
    },
    restore() {
        const v = getLocalStorageItem('searchOptions') ?? 3;
        this.title = (v & 1) === 1;
        this.note  = (v & 2) === 2;
        this.tags  = (v & 4) === 4;
        $('#somenu_title').toggleClass('mtt-item-checked', !!this.title);
        $('#somenu_note').toggleClass('mtt-item-checked', !!this.note);
        $('#somenu_tags').toggleClass('mtt-item-checked', !!this.tags);
    },
    toggleOption(opt) {
        if (opt === 'title') {
            this.title = !this.title;
            $('#somenu_title').toggleClass('mtt-item-checked', !!this.title);
        }
        else if (opt === 'note') {
            this.note = !this.note;
            $('#somenu_note').toggleClass('mtt-item-checked', !!this.note);
        }
        else if (opt === 'tags') {
            this.tags = !this.tags;
            $('#somenu_tags').toggleClass('mtt-item-checked', !!this.tags);
        }
    }
}

const mtt = window.mytinytodo = {

    theme: {
        newTaskFlashColor: '#ffffaa',
        editTaskFlashColor: '#bbffaa',
        deleteTaskFlashColor: '#ffaaaa',
        msgFlashColor: '#ffffff',
        isDarkMode() {
            if (document.documentElement.dataset.appearance === 'system') {
                return document.documentElement.dataset.systemAppearance === 'dark' ? true : false;
            }
            return document.documentElement.dataset.appearance === 'dark' ? true : false;
        }
    },

    actions: {},
    /** @type {Object.<string,mttMenu>} */
    menus: {},
    mttUrl: '',
    homeUrl: '',
    apiUrl: '',
    goPrefix: '',
    routerPrefix: '',
    /** @type MytinytodoAjaxApi */
    db: null,
    options: {
        token: '',
        title: '',
        openList: 0,
        autotag: false,
        instantSearch: true,
        tagPreview: false,
        tagPreviewDelay: 700, //milliseconds
        ajaxAnimationDelay: 200,
        saveShowNotes: false,
        showdate: false,
        showdateInline: false,
        firstdayofweek: 1,
        touchDevice: false,
        calendarIcon: 'calendar.png', // need themeUrl+icon
        history: true,
        markdown: true,
        viewTaskOnClick: false,
        newTaskCounter: false,
        newTaskCounterIcon: false,
        flashMaxVisible: 3, // maximum number of simultaneously visible notifications
        flashInfoTimeout: 5000, // auto-dismiss timeout for info notifications in ms
        flashErrorTimeout: 10000, // auto-dismiss timeout for error notifications in ms
    },

    timers: {
        previewtag: 0,
        ajaxAnimation: 0,
        newTaskCounter: 0,
        searchTags: 0,
        searchSelTasksTags: 0,
    },

    lang: {
        __lang: null,

        daysMin: [],
        daysLong: [],
        monthsShort: [],
        monthsLong: [],

        get: function(v) {
            if(this.__lang[v]) return this.__lang[v];
            else return v;
        },

        init: function(lang)
        {
            this.__lang = lang;
            this.daysMin = this.__lang.daysMin;
            this.daysLong = this.__lang.daysLong;
            this.monthsShort = this.__lang.monthsShort;
            this.monthsLong = this.__lang.monthsLong;
        },

        isRTL: function() {
            return this.get('_rtl') > 0 ? true : false;
        }
    },

    pages: {
        current: null,
        prev: [],
        curPageId: function() {
            const cur = this.current;
            return cur ? cur.page : undefined;
        },
        prevPageId: function() {
            const prev = this.prev[this.prev.length - 1];
            return prev ? prev.page : undefined;
        }
    },

    pageDefault: {
        page: 'tasks',
        pageClass: '',
        lastScrollTop: 0,
        onOpen: function() { this.loadLists(); }
    },

    curList: function(){
        return curList;
    },

    flag: flag,
    lastHistoryState: null,

    // procs
    setApiDriver: function(driver)
    {
        // TODO: rename mtt.db to .api
        this.db = new driver({
            useREST: false
        });
        return this;
    },

    init: function(options)
    {
        // required properties
        if (options.hasOwnProperty('lang')) {
            this.lang.init(options.lang);
            delete options.lang;
        }
        if (options.hasOwnProperty('mttUrl')) {
            this.mttUrl = options.mttUrl;
            delete options.mttUrl;
        }
        if (options.hasOwnProperty('apiUrl')) {
            this.apiUrl = options.apiUrl;
            delete options.apiUrl;
        }
        else {
            this.apiUrl = this.mttUrl + 'index.php?_api=/';
        }
        if (options.hasOwnProperty('routerPrefix')) {
            this.routerPrefix = options.routerPrefix;
            delete options.routerPrefix;
        }
        else {
            this.routerPrefix = this.mttUrl + 'index.php?p=/';
        }
        if (options.hasOwnProperty('goPrefix')) {
            this.goPrefix = options.goPrefix;
            delete options.goPrefix;
        }
        else {
            this.goPrefix = this.mttUrl + 'index.php?';
        }
        if (options.hasOwnProperty('db')) {
            delete options.db;
        }
        if (options.hasOwnProperty('homeUrl')) {
            this.homeUrl = options.homeUrl;
            delete options.homeUrl;
        }
        else {
            this.homeUrl = this.mttUrl;
        }
        if ( ! options.hasOwnProperty('touchDevice') ) {
            this.options.touchDevice = ('ontouchend' in document);
        }

        jQuery.extend(this.options, options);

        if (this.options.token) {
            jQuery.ajaxSetup( { headers: { "MTT-Token": this.options.token } } )
        }

        flag.needAuth = options.needAuth ? true : false;
        flag.isLogged = options.isLogged ? true : false;

        if (this.options.showdate) {
            $('#mtt').addClass('show-date');
        }
        if (this.options.showdateInline) {
            $('#mtt').addClass('date-inline');
        }

        // handlers
        $('#usermenu').click(function(){
            if (!mtt.menus.usermenu) mtt.menus.usermenu = new mttMenu('usermenucontainer', {
                alignRight: true,
                onclick: function(el, menu){
                    if (el.id === 'usermenu--logout') return logout();
                    const href = $(el).find('a').attr('href');
                    if (href)
                        window.location.assign(href); //workaround for edge cases with links in mttMenu
                    //return true;
                }
            });
            mtt.menus.usermenu.show(this);
        });


        $('.mtt-tabs-new-button').click(function(){
            addList();
        });

        $('.mtt-tabs-select-button').click(function(event){
            if (!mtt.menus.selectlist) {
                mtt.menus.selectlist = new mttMenu( 'slmenucontainer', { onclick:slmenuSelect, alignRight: true } );
            }
            mtt.menus.selectlist.show(this);
        });


        $('#newtask_form').submit(function(){
            submitNewTask(this);
            return false;
        });

        $('#newtask_submit').mousedown(function(e){
            e.preventDefault(); //keep the focus in #task
            $('#newtask_form').submit();
        });

        $('#newtask_adv').click(function(){
            showEditForm(1);
            return false;
        });

        $('#task').keydown(function(event){
            if(event.keyCode == 27) {
                $(this).val('');
            }
        }).focusin(function(){
            $('#task_placeholder').removeClass('placeholding');
            $('#toolbar').addClass('mtt-intask');
        }).focusout(function(){
            if('' == $(this).val()) $('#task_placeholder').addClass('placeholding');
            $('#toolbar').removeClass('mtt-intask');
        });


        $('#search_options').click(function(event){
            if (!mtt.menus.searchoptions) {
                mtt.menus.searchoptions = new mttMenu( 'searchoptionscontainer', { onclick: function(el, menu){
                    if (el.dataset.opt) {
                        searchOptions.toggleOption(el.dataset.opt);
                        searchOptions.save();
                        searchTasks(true);
                    }
                }});
            }
            mtt.menus.searchoptions.show(this);
        });



        $('#search_close').click(function(){
            liveSearchToggle(0);
            return false;
        });

        $('#search').keyup(function(event){
            if(event.keyCode == 27) return;
            if($(this).val() == '') $('#search_close').hide();  //actual value is only on keyup
            else $('#search_close').show();
            if (mtt.options.instantSearch) {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function(){searchTasks()}, 500);
            }
        })
        .keydown(function(event){
            if(event.keyCode == 27) {  // cancel on Esc (NB: no esc event on keypress in Chrome and on keyup in Opera)
                if($(this).val() != '') {
                    $(this).val('');
                    $('#search_close').hide();
                    searchTasks();
                }
                else {
                    liveSearchToggle(0);
                }
                return false; //need to return false in firefox (for AJAX?)
            }
            else if ( event.keyCode == 13 ) {
                searchTasks(true);
                return false;
            }
        }).focusin(function(){
            $('#toolbar').addClass('mtt-insearch');
        }).focusout(function(){
            $('#toolbar').removeClass('mtt-insearch');
        });


        $('#taskview').click(function(){
            if (!mtt.menus.taskview) mtt.menus.taskview = new mttMenu('taskviewcontainer', { onclick: function (el,menu){
                if (el.id == 'view_tasks') filter.due = '';
                else if (el.id == 'view_past') filter.due = 'past';
                else if (el.id == 'view_today') filter.due = 'today';
                else if (el.id == 'view_soon') filter.due = 'soon';
                pagination.page = 1;
                loadTasks({ isPagination:1 })
            }});
            mtt.menus.taskview.show(this);
        });

        $('#mtt-tag-filters').on('click', '.mtt-filter-close', function(){
            cancelTagFilter($(this).attr('tagid'));
        });

        $('#mtt-tag-toolbar-close').click(function(){
            cancelTagFilter(0);
        });

        $('#tagcloudbtn').click(function(){
            if (curList.id == -1) {
                $('#tagcloudAllLists').prop('checked', true).prop('disabled', true);
            }
            else {
                $('#tagcloudAllLists').prop('checked', flag.showTagsFromAllLists).prop('disabled', false);
            }
            if (!mtt.menus.tagcloud) mtt.menus.tagcloud = new mttMenu('tagcloud', {
                beforeShow: function(){
                    if (flag.tagsChanged) {
                        $('#tagcloudcontent').html('');
                        $('#tagcloudload').show();
                        loadTags(curList.id, function() {
                            $('#tagcloudload').hide();
                            document.getElementById('tagcloudSearch').value = '';
                        });
                    }
                },
                alignRight: true,
                onClose: function(){
                    document.getElementById('tagcloudSearch').value = '';
                    searchTags();
                }
            });
            mtt.menus.tagcloud.show(this);
        });

        $('#tagcloudSearch').keyup(function(event) {
            if (event.keyCode == 27) return;
            clearTimeout(mtt.timers.searchTags);
            mtt.timers.searchTags = setTimeout(function(){searchTags()}, 400);

        })
        .keydown(function(event){
            if (event.keyCode == 27) { // Cancel on Esc
                if (this.value === '') return; //allow to close the popup
                this.value = '';
                clearTimeout(mtt.timers.searchTags);
                searchTags();
                return false;
            }
        })

        $('#tagcloudcancel').click(function(){
            if(mtt.menus.tagcloud) mtt.menus.tagcloud.close();
        });

        $('#tagcloudcontent').on('click', '.tag', function(event){
            //tag is not escaped
            addFilterTag( this.dataset.tag, this.dataset.tagId, (event.metaKey || event.ctrlKey ? true : false) );
            if (mtt.menus.tagcloud)
                mtt.menus.tagcloud.close();
            return false;
        });

        $('#tagcloudAllLists').click(function(){
            flag.showTagsFromAllLists = this.checked;
            $('#tagcloudcontent').html('');
            $('#tagcloudload').show();
            loadTags(curList.id, function(){
                $('#tagcloudload').hide();
                $('#tagcloudSearch').val('');
            });
        });

        $('#sortmenubtn').click(function(){
            if (!mtt.menus.sort) {
                mtt.menus.sort = new mttMenu('sortmenucontainer', {
                    onclick: sortMenuClick
                });
            }
            mtt.menus.sort.show(this);
        });

        $('#seltasksactionbtn').click(function(){
            if (!mtt.menus.seltasksaction) {
                mtt.menus.seltasksaction = new mttMenu('seltasksactioncontainer', {
                    onclick: selectedTasksActionClick
                });
            }
            mtt.menus.seltasksaction.show(this);
        });

        $('#seltaskstagsbtn').click(function(){
            const caller = this;
            if (!selectedTasks().length) {
                return false;
            }
            if (mtt.menus.seltaskstags && mtt.menus.seltaskstags.isOpen) {
                mtt.menus.seltaskstags.close();
                return false;
            }
            flag.selTasksTagsChanged = false;
            loadSelTasksTags(function(){
                if (!mtt.menus.seltaskstags) {
                    mtt.menus.seltaskstags = new mttMenu('seltaskstagscontainer', {
                        beforeShow: function(){
                            updateSelTasksTagsAllListsCheckbox();
                            const search = document.getElementById('seltaskstagsSearch');
                            if (search) search.value = '';
                            renderSelTasksTags();
                        },
                        onClose: function(){
                            const search = document.getElementById('seltaskstagsSearch');
                            if (search) search.value = '';
                            if (flag.selTasksTagsMenuReopening || !flag.selTasksTagsChanged) {
                                return;
                            }
                            flag.selTasksTagsChanged = false;
                            const listId = curList.id;
                            switchSelectTasksMode(false);
                            setTimeout(function(){
                                if (curList && curList.id === listId) {
                                    loadTasks({ isPagination:1 });
                                }
                            }, 0);
                        },
                        alignRight: true
                    });
                }
                mtt.menus.seltaskstags.show(caller);
            });
            return false;
        });

        $('#seltaskstagsAllLists').click(function(){
            flag.showTagsFromAllLists = this.checked;
            flag.tagsChanged = true;
            const search = document.getElementById('seltaskstagsSearch');
            if (search) search.value = '';
            const menu = mtt.menus.seltaskstags;
            if (!menu) {
                return;
            }
            const caller = menu.caller || document.getElementById('seltaskstagsbtn');
            flag.selTasksTagsMenuReopening = true;
            menu.close();
            flag.selTasksTagsMenuReopening = false;
            loadSelTasksTags(function(){
                menu.show(caller);
            });
        });

        $('#seltaskstagsSearch').keyup(function(event){
            if (event.keyCode == 27) return;
            clearTimeout(mtt.timers.searchSelTasksTags);
            mtt.timers.searchSelTasksTags = setTimeout(function(){renderSelTasksTags()}, 400);
        })
        .keydown(function(event){
            if (event.keyCode == 27) {
                if (this.value === '') return; // allow to close the menu
                this.value = '';
                clearTimeout(mtt.timers.searchSelTasksTags);
                renderSelTasksTags();
                return false;
            }
        });

        $('#seltaskstagscontent').on('click', 'li', function(event){
            if ($(this).is('.mtt-item-disabled')) {
                return false;
            }
            const tagId = parseInt(this.dataset.tagId, 10);
            if (!tagId) {
                return false;
            }
            const ids = selectedTasks();
            if (!ids.length) {
                return false;
            }
            const add = !commonTagIdsForSelectedTasks().has(String(tagId));
            const $item = $(this);
            $item.addClass('mtt-item-disabled');

            const params = { ids: ids };
            if (add) params.tagsAdd = [tagId];
            else params.tagsRemove = [tagId];

            mtt.db.request('setTasksTags', params, function(json){
                if (json && json.ok && json.list) {
                    for (const item of json.list) {
                        updateTaskRowTags(item);
                    }
                    if (json.total) {
                        flag.selTasksTagsChanged = true;
                    }
                    flag.tagsChanged = true;
                }
                $item.removeClass('mtt-item-disabled');
                renderSelTasksTags();
            });
            return false;
        });

        $('#mtt-notes-show').click(function(e){
            toggleAllNotes(1, e);
            this.blur();
            return false;
        });

        $('#mtt-notes-hide').click(function(e){
            toggleAllNotes(0, e);
            this.blur();
            return false;
        });

        $('#seltask_all').click(function(){
            stateSelectedTasks(this.checked ? true : false);
        })

        $('#seltasksbtn').click(function(e){
            switchSelectTasksMode();
            return false;
        });

        $('#tasklist').on('click', 'input.mtt-multi-task', function(e){
            refreshSelectedTasksCnt();
        });

        // Tabs
        $('#lists').on('click', 'li.mtt-tab', function(event) {
            var listId = this.id.split('_', 2)[1];
            if (listId === 'all') listId = -1;
            if(event.metaKey || event.ctrlKey) {
                // hide the tab
                hideList(listId);
                return false;
            }
            tabSelect(listId);
            return false;
        });

        $('#lists').on('click', 'li.mtt-tab .list-action', function(){
            listMenu(this);
            return false;   //stop bubble to tab click
        });


        // edit form handlers
        $('#alltags_show').click(function(){
            toggleEditAllTags(1);
            return false;
        });

        $('#alltags_hide').click(function(){
            toggleEditAllTags(0);
            return false;
        });

        $('#taskedit_form').submit(function(){
            return saveTask(this);
        });

        $('#alltags').on('click', '.tag', function(){
            addEditTag(this.dataset.tag);
            return false;
        });

        $("#duedate").datepicker({
            dateFormat: mtt.duedatepickerformat(),
            firstDay: mtt.options.firstdayofweek,
            showOn: 'button',
            buttonImage: mtt.options.calendarIcon,
            buttonImageOnly: true,
            constrainInput: false,
            duration:'',
            dayNamesMin:mtt.lang.daysMin,
            dayNames:mtt.lang.daysLong,
            monthNamesShort:mtt.lang.monthsShort,
            monthNames:mtt.lang.monthsLong,
            changeMonth: true,
            changeYear: true,
            isRTL: mtt.lang.isRTL()
        });

        function ac_split( val ) {
            return val.split( /,\s*/ );
        }
        function ac_extractLast( term ) {
            return ac_split( term ).pop();
        }

        $("#edittags").autocomplete({
            source: function(request, response) {
                var taskId = document.getElementById('taskedit_form').id.value;
                var listId = (taskId != '') ? taskList[taskId].listId : curList.id;
                if (flag.showTagsFromAllLists) {
                    listId = -1;
                }
                mtt.db.request('suggestTags', {list:listId, q:ac_extractLast(request.term)}, function(json){
                    response(json);
                })
            },/*
            search: function() {
                // custom minLength
                var term = ac_extractLast( this.value );
                if ( term.length < 2 ) {
                  return false;
                }
            },*/
            focus: function() {
                // prevent value inserted on focus using keyboard
                return false;
            },
            select: function( event, ui ) {
                var terms = ac_split( this.value );
                terms.pop(); // remove the current input
                terms.push( ui.item.value ); // add the selected item
                terms.push( "" ); // add placeholder to get the comma-and-space at the end
                this.value = terms.join( ", " );
                return false;
            }
        });

        $('#taskedit_form').find('select,input,textarea').bind('change keypress', function(){
            flag.editFormChanged = true;
        });

        $('#taskviewer_edit_btn').on('click', function() {
            const id = document.getElementById('page_taskviewer').dataset.id;
            editTask(id);
        });

        $('#taskedit_note_edit_btn').on('click', function() {
            toggleNotePreview(0);
        });
        $('#taskedit_note_preview_btn').on('click', function() {
            toggleNotePreview(1);
        });

        if (this.options.touchDevice) {
            this.options.viewTaskOnClick = true;
        }

        if (this.options.viewTaskOnClick) {
            $('#mtt').addClass('view-task-on-click');
        }

        // tasklist handlers
        $("#tasklist").on('click', '> li.task-row .task-title', function(e) {
            if ( findParentNode(e.target, 'A') ) {
                return; //ignore clicks on links
            }
            const li = findParentNode(this, 'LI');
            if (li && li.id) {
                if (e.altKey) {
                    viewTask(li.dataset.id);
                    return;
                }
                if (mtt.options.viewTaskOnClick) {
                    viewTask(li.dataset.id);
                }
            }
        });

        $('#tasklist').on('dblclick', '> li.task-row .task-middle, > li.task-row .task-note-block', function(){
            let id = parseInt(getLiTaskId(this));
            if (id && isTaskEditable(taskList[id])) {
                //clear selection
                if (document.selection && document.selection.empty && document.selection.createRange().text)
                    document.selection.empty();
                else if (window.getSelection)
                    window.getSelection().removeAllRanges();
                editTask(id);
            }
        });

        $('#tasklist').on('click', '.taskactionbtn', function(){
            var id = parseInt(getLiTaskId(this));
            if (id && isTaskEditable(taskList[id])) taskContextMenu(this, id);
            return false;
        });

        $('#tasklist').on('click', 'input[type=checkbox].mtt-complete-btn', function(){
            const id = parseInt(getLiTaskId(this));
            if (!isTaskEditable(taskList[id])) {
                this.checked = !this.checked;
                return false;
            }
            if (id) completeTask(id, this);
            //return false;
        });

        $('#tasklist').on('click', '.task-toggle', function(){
            var id = getLiTaskId(this);
            if(id) $('#taskrow_'+id).toggleClass('task-expanded');
            return false;
        });

        $('#tasklist').on('click', '.tag', function(event){
            clearTimeout(mtt.timers.previewtag);
            $('#tasklist li').removeClass('not-in-tagpreview');
            //tag is not escaped
            addFilterTag(this.dataset.tag, this.dataset.tagId, (event.metaKey || event.ctrlKey ? true : false) );
            return false;
        });

        if (this.options.tagPreview && !this.options.touchDevice) {
            $('#tasklist').on('mouseover mouseout', '.tag', function(event){
                const cl = 'tag-id-' + this.dataset.tagId;
                const sel = (event.metaKey || event.ctrlKey) ? 'li.'+cl : 'li:not(.'+cl+')';
                if (event.type == 'mouseover') {
                    mtt.timers.previewtag = setTimeout( function(){
                        $('#tasklist '+sel).addClass('not-in-tagpreview');
                    }, mtt.options.tagPreviewDelay);
                }
                else {
                    clearTimeout(mtt.timers.previewtag);
                    $('#tasklist li').removeClass('not-in-tagpreview');
                }
            });
        }

        $("#tasklist").sortable({
            items: '> :not(.task-completed)',
            cancel: 'span,input,a,textarea,.task-note-block',
            delay: 150,
            start: tasklistSortStart,
            update: tasklistSortUpdated,
            placeholder: 'mtt-task-placeholder',
            cursor: 'grabbing'
        });


        $("#lists ul").sortable({
            delay: 150,
            update: listOrderChanged,
            items: '> :not(#list_all)',
            forcePlaceholderSize : true,
            placeholder: 'mtt-tab mtt-tab-sort-placeholder',
            cursor: 'grabbing'
        });


        if (this.options.touchDevice) {
            $("#tasklist").disableSelection();
            $("#tasklist").sortable('option', {
                axis: 'y',
                delay: 50,
                cancel: 'input',
                distance: 0
            });
            /*$('#cmenu_note').hide();*/
            $("#lists ul").sortable('disable');
            $("#mtt").addClass("touch-device");
        }

        $("#pagination>ul").on("click", "li", function(){
            pagination.page = this.dataset.page;
            loadTasks({isPagination:1});
        });
        $("#pagination>select").on("change", function(){
            pagination.limit = this.value;
            setLocalStorageItem('paginationLimit', pagination.limit);
            this.blur();
            loadTasks();
        });


        // AJAX Errors
        $(document).ajaxSend(function(r,s){
            //removeAllFlashMessages();
            clearTimeout(mtt.timers.ajaxAnimation);
            mtt.timers.ajaxAnimation = setTimeout( function(){
                $("#mtt").addClass("ajax-loading");
            }, mtt.options.ajaxAnimationDelay );
        });

        $(document).ajaxStop(function(r,s){
            clearTimeout(mtt.timers.ajaxAnimation);
            $("#mtt").removeClass("ajax-loading");
        });

        $(document).ajaxError(function(event, request, settings) {
            let errtxt;
            if (request.status == 0)
                errtxt = 'Bad connection';
            else if (request.responseJSON && request.responseJSON.error)
                errtxt = request.responseJSON.error;
            else if(request.status == 403)
                errtxt = request.responseText;
            else if (request.status != 200)
                errtxt = 'HTTP: '+request.status+'/'+request.statusText + "\n" + request.responseText;
            else
                errtxt = request.responseText;
            flashError(mtt.lang.get('error'), errtxt);
        });


        // Settings
        $(document).on('click', 'a[data-settings-action]', function(event) {
            const action = this.dataset.settingsAction;
            if (action == 'ext-activate' || action == 'ext-deactivate') {
                activateExtension(action == 'ext-activate' ? true : false, this.dataset.ext);
            }
            return false;
        });

        $("#settings_container").on('submit', 'form', function() {
            saveSettings(this);
            return false;
        });

        $("#settings_container").on('submit', '#ext_settings_form', function() {
            saveExtensionSettings(this);
            return false;
        });

        $(document).on('click', '.mtt-back-button', function() {
            mtt.pageBack(true);
            this.blur();
            return false;
        });

        $(window).bind('beforeunload', function() {
            if (mtt.pages.current && mtt.pages.current.page == 'taskedit' && flag.editFormChanged) {
                return mtt.lang.get('confirmLeave');
            }
        });

        $("#page_settings").on('click', 'a[data-ext-settings-action],button[data-ext-settings-action]', function() {
            extensionSettingsAction(this.dataset.extSettingsAction, this.dataset.ext);
            return false;
        });

        $("#page_settings").on('click', 'a[data-cp-action],button[data-cp-action]', function() {
            cpAction(this, this.dataset.cpAction)
            return false;
        });


        // tab menu
        this.addAction('listSelected', tabmenuOnListSelected);

        // task context menu
        this.addAction('listsLoaded', cmenuOnListsLoaded);
        this.addAction('listRenamed', cmenuOnListRenamed);
        this.addAction('listAdded', cmenuOnListAdded);
        this.addAction('listSelected', cmenuOnListSelected);
        this.addAction('listOrderChanged', cmenuOnListOrderChanged);
        this.addAction('listHidden', cmenuOnListHidden);

        // select list menu
        this.addAction('listsLoaded', slmenuOnListsLoaded);
        this.addAction('listRenamed', slmenuOnListRenamed);
        this.addAction('listAdded', slmenuOnListAdded);
        this.addAction('listSelected', slmenuOnListSelected);
        this.addAction('listOrderChanged', slmenuOnListsLoaded);
        this.addAction('listHidden', slmenuOnListHidden);

        //History
        if (this.options.history) {
            window.onpopstate = historyOnPopState;
            window.history.scrollRestoration = 'manual';
        }

        // Appearance mode for CSS
        if (window.matchMedia) {
            document.documentElement.setAttribute('data-system-appearance', window.matchMedia("(prefers-color-scheme: dark)").matches ? 'dark' : 'light');
            // TODO: use MediaQueryList.onchange since Safari 14 (macos 10.14) is min target
            window.matchMedia('(prefers-color-scheme: dark)').addListener(function (e) {
              document.documentElement.setAttribute('data-system-appearance', e.matches ? 'dark' : 'light');
            });
        }

        // Counter
        if (this.options.newTaskCounter /* TODO: && !flag.readOnly */) {
            this.addAction('listsLoaded', newTaskCounterStart);
            this.addAction('listSelected', newTaskCounterOnListSelected)
            if (this.options.newTaskCounterIcon) {
                this.addAction('newTaskCounterUpdated', newTaskCounterUpdated);
            }
        }

        this.doAction( 'init' );

        return this;
    },

    addAction: function(action, proc)
    {
        if(!this.actions[action]) this.actions[action] = new Array();
        this.actions[action].push(proc);
    },

    doAction: function(action, opts)
    {
        if(!this.actions[action]) return;
        for(var i in this.actions[action]) {
            this.actions[action][i](opts);
        }
    },

    setOptions: function(opts) {
        jQuery.extend(this.options, opts);
    },

    run: function()
    {
        const path = mtt.parseAnchor();

        updateAccessStatus();
        searchOptions.restore();

        if (path.settings) {
            showSettings(path.settings == 'json' ? 1 : 0);
        }
        else if ( (path.search || path.tags) && path.list) {
            filter.search = path.search;
            if (path.tags) {
                for (const tag of path.tags) {
                    mtt.filter.addTag(tag[0], tag[1], tag[2]);
                }
            }
            this.pageSet('tasks', '');
            this.loadLists();
        }
        else {
            this.pageSet('tasks', '');
            this.loadLists();
        }
    },

    loadLists: function()
    {
        if (filter.search != '') {
            //filter.search = '' will be in tabSelect
            $('#searchbarkeyword').text('');
            $('#searchbar').hide();
        }
        $('#page_tasks').hide();
        $('#tasklist').html('');
        $('#tasks_info').hide();

        tabLists.clear();

        this.db.loadLists({username: this.options.username}, function(res)
        {
            var ti = '';
            var openListId = 0;

            if (res && res.total && res.list)
            {
                // open required or last opened or first non-hidden list
                let list;
                if (mtt.options.openList) {
                    list = res.list.find( item => mtt.options.openList == item.id );
                }
                else {
                    const lastOpenList = getLocalStorageItem('lastList');
                    if (lastOpenList && !flag.foreignUser) {
                        list = res.list.find( item => !item.hidden && lastOpenList == item.id );
                    }
                    if (!list) {
                        list = res.list.find( item => !item.hidden );
                    }
                }
                if (list) {
                    openListId = list.id;
                }
                tabLists.lastTime = res.time;

                const hiddenLists = [];
                res.list.forEach( (item) => {
                    item.lastTime = res.time;
                    item.nameText = dehtml(item.name);
                    if ( item.id == -1 ) {
                        tabLists._alltasks = item;
                        ti += prepareListHtml(item);
                    }
                    else if (item.hidden) {
                        hiddenLists.push(item);
                    }
                    else {
                        tabLists.add(item);
                        ti += prepareListHtml(item);
                    }
                });
                // hidden lists to the end
                for (const item of hiddenLists) {
                    tabLists.add(item);
                    ti += prepareListHtml(item);
                }
            }

            if (openListId == 0) {
                curList = 0;
            }

            if (mtt.options.markdown == true) {
                $('#mtt').addClass('markdown-enabled');
            }

            if (tabLists.length() > 0) {
                $('#mtt').removeClass('no-lists');
            }
            else {
                $('#mtt').addClass('no-lists');
            }

            if (mtt.options.openList != 0 && openListId == 0 && (flag.isLogged || mtt.options.username != '')) {
                // cant open list - not found
                $('#tasks_info .v').text(mtt.lang.get('listNotFound'))
                $('#tasks_info').show();
            }
            else if (tabLists.length() == 0) {
                if (mtt.options.username == '') // homepage
                    $('#tasks_info .v').text(mtt.lang.get('welcome'));
                else if (flag.readOnly)
                    $('#tasks_info .v').text(mtt.lang.get('noPublicLists'));
                else
                    $('#tasks_info .v').text(mtt.lang.get('listNotFound'))
                $('#tasks_info').show();
            }

            const limit = getLocalStorageItem('paginationLimit');
            if (limit) pagination.limit = limit;
            mtt.options.openList = 0;
            $('#lists .mtt-tab-selected').removeClass('mtt-tab-selected');
            $('#mtt').addClass('no-list-selected');
            $('#lists ul').html(ti);
            $('#lists').show();
            mtt.doAction('listsLoaded');

            if (tabLists.length() > 0 && openListId != 0) {
                tabSelect(openListId);
            }
            $('#page_tasks').show();
        });
    },

    duedatepickerformat: function()
    {
        if (!this.options.duedatepickerformat)
            return 'yy-mm-dd';

        const s = this.options.duedatepickerformat.replace(/(.)/g, function(t,s) {
            switch(t) {
                case 'Y': return 'yy';
                case 'y': return 'yy';
                case 'd': return 'dd';
                case 'j': return 'd';
                case 'm': return 'mm';
                case 'M': return 'M';
                case 'n': return 'm';
                case ' ':
                case '/':
                case '.':
                case '-': return t;
                default: return '';
            }
        });

        if (s == '')
            return 'yy-mm-dd';
        return s;
    },

    errorDenied: function()
    {
        flashError(this.lang.get('denied'));
    },

    pageSet: function(page, pageClass)
    {
        if (this.pages.current) {
            var prev = this.pages.current;
            prev.lastScrollTop = $(window).scrollTop();
            this.pages.prev.push(this.pages.current);
            $('#mtt').removeClass('page-' + prev.page);
            $('#page_'+ prev.page).removeClass('mtt-page-'+prev.page.pageClass).hide();
        }
        $(window).scrollTop(0);
        this.pages.current = { page:page, pageClass:pageClass };
        $('#mtt').addClass('page-' + page);
        $('#page_'+ this.pages.current.page).show().addClass('mtt-page-'+ this.pages.current.pageClass);
    },

    pageBack: function(clicked)
    {
        removeAllFlashMessages();
        $(document).off('keydown.mttback');
        // If clicked on back button in settings or taskviewer we'll use history navigation
        if ( clicked && this.pages.current && this.pages.prev.length > 0 &&
            ((mtt.pages.current.page == 'ajax' && mtt.pages.current.pageClass == 'settings')
              || mtt.pages.current.page == 'taskviewer') ) {
            window.history.back();
            return;
        }
        if (this.pages.current.page == 'tasks') {
            return;
        }
        if (this.pages.current) {
            var prev = this.pages.current;
            $('#mtt').removeClass('page-' + prev.page);
            $('#page_'+ prev.page).removeClass('mtt-page-'+prev.pageClass);
            $('#page_'+ prev.page).hide();
        }
        var cur = this.pages.prev.pop();
        this.pages.current = cur ? cur : this.pageDefault;
        $('#mtt').addClass('page-' + this.pages.current.page);
        $('#page_'+ this.pages.current.page).addClass('mtt-page-'+ this.pages.current.pageClass).show();
        $(window).scrollTop(this.pages.current.lastScrollTop);
        if (!cur && this.pages.current.onOpen) {
            this.pages.current.onOpen.call(this);
        }
    },


    filter: {
        _filters: [],

        clear() {
            this._filters = [];
            $('#mtt-tag-toolbar').hide();
            $('#mtt-tag-filters').html('');
        },

        addTag(tagId, tag, exclude)
        {
            //Catch 'any tag' filter
            if (tagId == -2) {
                tagId = -1;
                tag = '^';
                exclude = true
            }
            if (tagId == -1) {
                // 'no tags' and 'any tag' are exclusive filters: drop all other selected tags
                const current = (this._filters.length === 1) ? this._filters[0] : null;
                if (current && current.tagId == -1 && !!current.exclude === !!exclude)
                    return false;
                this.clear();
            }
            for (const filter of this._filters) {
                if (filter.tagId && filter.tagId == tagId)
                    return false;
            }
            this._filters.push({tagId:tagId, tag:tag, exclude:exclude});
            if (tagId == -1) {
                // for display purposes only
                tag = exclude ? mtt.lang.get('withAnyTag') : mtt.lang.get('withoutTags');
                exclude = false;
            }
            const tagHtml = this.prepareTagHtml(tagId, tag, ['tag-filter', 'tag-id-'+tagId, exclude ? 'tag-filter-exclude' : '']) ;
            $('#mtt-tag-filters').append(tagHtml);
            $('#mtt-tag-toolbar').show();
            return true;
        },

        cancelTag(tagId)
        {
            for (let i in this._filters) {
                if (this._filters[i].tagId && this._filters[i].tagId == tagId) {
                    this._filters.splice(i, 1);
                    $('#mtt-tag-filters .tag-filter.tag-id-'+tagId).remove();
                    if (this._filters.length == 0) {
                        $('#mtt-tag-toolbar').hide();
                    }
                    return true;
                }
            }
            return false;
        },

        getTags(forTaskFilter)
        {
            const a = [];
            for (const filter of this._filters) {
                if (!filter.tagId)
                    continue;
                if (filter.exclude) {
                    if (forTaskFilter)
                        a.push('^' + filter.tag);
                }
                else if (forTaskFilter || filter.tagId != -1) {
                    // in tag names mode skip synthetic filters such as 'no tags'/'any tag' (tagId=-1)
                    a.push(filter.tag);
                }
            }
            return a.join(forTaskFilter ? ',' : ', ');
        },

        prepareTagHtml(tagId, tag, classes)
        {
            // tag is not escaped
            return `<span class="${classes.join(' ')} mtt-filter-close" tagid="${tagId}">` +
                   `<span class="tag-filter-text">${escapeHtml(tag)}</span>` +
                   `<span class="tag-filter-btn"></span></span>`;
        }
    },

    parseAnchor: function()
    {
        if (location.hash == '')
            return false;
        const h = location.hash.substring(1);
        const a = h.split("/");
        const p = {};
        let s = '';

        for (let i = 0; i < a.length; i++)
        {
            s = a[i];
            switch(s) {
                //case "u": p.username = a[++i]; break;
                case "list": if (a[++i].match(/^-?\d+$/)) { p.list = a[i]; }
                             else if (a[i] === 'alltasks') { p.list = '-1'; }
                             break;
                case "alltasks": p.list = '-1'; break;
                case "settings": p.settings = true; break;
                case "settings.json": p.settings = 'json'; break;
                case "search":   p.search = decodeURIComponent(a[++i]); break;
                case "tags": if (p.list) p.tags = decodeURIComponent(a[++i]); break;
            }
        }

        if (p.list)
            this.options.openList = p.list;

        if (p.tags) {
            let i = -100;
            const aTags = [];
            let special = null;
            for (let tag of p.tags.split(',')) {
                tag = tag.trim();
                if (tag === '')
                    continue;
                if (tag === '^') {
                    special = [-1, '^', false]; // no tags, same as tag cloud click
                }
                else if (tag === '^^') {
                    special = [-1, '^', true]; // any tag, same as tag cloud click
                }
                else if (tag.startsWith('^')) {
                    aTags.push([--i, tag.replace(/^\^+/, ''), true]);
                }
                else {
                    aTags.push([--i, tag, false]);
                }
            }
            // 'no tags' and 'any tag' are exclusive: they win over ordinary tags in the same url
            p.tags = special ? [special] : aTags;
        }

        return p;
    },

    urlForList: function(list, addFilters)
    {
        const l = list || curList;
        if (l === undefined)
            return '';
        const pathList = (l.id == -1) ? 'alltasks' : 'list/' + l.id;
        let ret = '#' + pathList;
        if (addFilters) {
            const tags = mtt.filter.getTags(true);
            if (tags)
                ret += '/tags/' + encodeURIComponent(tags);
            if (filter.search !== '')
                ret += '/search/' + encodeURIComponent(filter.search);
        }
        return ret;
    },

    urlForExport: function(format, list, key)
    {
        const l = list || curList;
        if (l === undefined) return '';
        if (!format.match(/^[a-z0-9-]+$/i)) return '';
        const sep = mtt.routerPrefix.indexOf('?') === -1 ? '?' : '&';
        let url = mtt.routerPrefix + 'export' + sep + 'list=' + l.id + '&format=' + encodeURIComponent(format);
        if (key) {
            url += '&key=' + encodeURIComponent(key);
        }
        return new URL(url, window.location.href).href;
    },

    urlForFeed: function(list)
    {
        list = list || curList;
        if (list === undefined) return '';
        const sep = mtt.routerPrefix.indexOf('?') === -1 ? '?' : '&';
        return new URL(mtt.routerPrefix + 'rss' + sep + 'list=' + list.id, window.location.href).href;
    },

    urlForSettings: function(json = 0)
    {
        if (json == 1) return mtt.routerPrefix + 'settings/general'; // + .json
        return mtt.routerPrefix + 'settings/general';
    },

    urlForExtSettings: function(ext)
    {
        return mtt.routerPrefix + 'controlpanel/ext-settings?ext=' + ext;
    },

    urlForTask: function(id)
    {
        return new URL(dehtml(mtt.goPrefix + 'task=' + id), window.location.href).href;
    }

}; // End of mytinytodo object

function addList()
{
    mttPrompt( mtt.lang.get('addList'), mtt.lang.get('addListDefault'), function(r)
    {
        mtt.db.request('addList', {name:r}, function(json){
            if (!parseInt(json.total))
                return;
            const item = json.list[0];
            const lastVisible = tabLists.lastVisibleId();

            if (tabLists.length() > 0) {
                tabLists.add(item);
                const html = prepareListHtml(item);
                if (lastVisible)
                    $('#list_'+lastVisible).after(html);
                else
                    $('#lists ul').append(html);

                tabLists.updateOrder();
                mtt.doAction('listAdded', item);
            }
            else {
                // first list created?
                mtt.loadLists();
            }
        });
    });
};

function renameCurList()
{
    if (!curList) return;
    mttPrompt( mtt.lang.get('renameList'), curList.nameText, function(r)
    {
        mtt.db.request('renameList', {list:curList.id, name:r}, function(json){
            if (!parseInt(json.total)) return;
            var item = json.list[0];
            curList = item;
            tabLists.replace(item);
            $('#list_'+curList.id).replaceWith(prepareListHtml(curList, true));
            mtt.doAction('listRenamed', item);
        });
    });
};

function deleteCurList()
{
    if (!curList) return false;
    mttConfirm( mtt.lang.get('deleteList'), function()
    {
        mtt.db.request('deleteList', {list:curList.id}, function(json){
            if (!parseInt(json.total)) return;
            mtt.loadLists();
        });
    });
};

function updatePublishMenuState(published)
{
    const access = parseInt(published) || 0;
    $('#listaccessmenucontainer li').removeClass('mtt-item-checked');
    $('#listaccess_'+access).addClass('mtt-item-checked');
    if (access) {
        $('#btnRssFeed').removeClass('mtt-item-disabled');
    }
    else {
        $('#btnRssFeed').addClass('mtt-item-disabled');
    }
}

function publishCurList(access)
{
    if(!curList) return false;
    access = parseInt(access) || 0;
    mtt.db.request('publishList', { list:curList.id, publish:access }, function(json){
        if(!parseInt(json.total)) return;
        curList.published = access;
        tabLists.replace(curList);
        updatePublishMenuState(access);
        $('#list_'+curList.id).replaceWith(prepareListHtml(curList, true));
    });
};

function enableFeedKeyInCurList()
{
    if (!curList)
        return false;
    mtt.db.request('enableFeedKey', {
        list: curList.id,
        enable: (curList.feedKey === undefined || curList.feedKey === '') ? 1 : 0
    }, function(json){
        if (!json.ok)
            return;
        curList.feedKey = json.list[0].feedKey || '';
        if (curList.feedKey) {
            $('#btnFeedKey').addClass('mtt-item-checked');
            $('#btnShowFeedKey').removeClass('mtt-item-disabled');
            mttAlert(curList.feedKey);
        }
        else {
            $('#btnFeedKey').removeClass('mtt-item-checked');
            $('#btnShowFeedKey').addClass('mtt-item-disabled');
        }
    });
};

function showFeedKeyInCurList()
{
    if (!curList || !curList.feedKey)
        return false;
    mttAlert(curList.feedKey);
};


/*  called from: setSort, tabSelect, liveSearchToggle, showCompletedToggle, clearCompleted
    and: cancelTagFilter, addFilterTag,  searchTasks  */
function loadTasks(opts)
{
    if (!curList)
        return false;
    updateSortUI(curList.sort);
    opts = opts || {};
    if (!flag.canManageList) {
        opts.saveSort = 0;
        opts.saveCompl = 0;
    }
    if (opts.clearTasklist) {
        $('#tasklist').html('');
        $('#total').html('');
    }
    const expandedTasks = {};
    if (!opts.isPagination) {
        pagination.page = 1;
        refreshPagination(null);
    }
    else {
        for (let id in taskList) {
            if (taskList[id].note != '' && $('#taskrow_'+id).is('.task-expanded'))
                expandedTasks[String(id)] = true;
        }
    }

    mtt.db.request('loadTasks', {
        list: curList.id,
        compl: curList.showCompl,
        sort: curList.sort,
        search: filter.search,
        searchOptions: searchOptions.asInt(),
        tag: mtt.filter.getTags(true),
        due: filter.due,
        saveCompl: opts.saveCompl,
        saveSort: opts.saveSort,
        limit: pagination.limit,
        page: pagination.page
    }, function(json){
        taskList.length = 0;
        taskCnt.total = taskCnt.totalOnPage = taskCnt.past = taskCnt.today = taskCnt.soon = 0;
        let tasks = '';
        $.each(json.list, function(i,item){
            tasks += mtt.prepareTaskStr(item, expandedTasks[String(item.id)] ? true : false);
            taskList[item.id] = item;
            changeTaskCnt(item, 1);
        });
        curList.lastTime = json.time;
        setNewTaskCounterForList(curList.id, 0);
        mtt.doAction("newTaskCounterUpdated", curList.id);
        if(opts.beforeShow && opts.beforeShow.call) {
            opts.beforeShow();
        }
        refreshPagination(json);
        refreshTaskCnt();
        $('#tasklist').html(tasks);
        if (opts.afterShow && opts.afterShow.call) {
            opts.afterShow();
        }
    });
};

function prepareListHtml(list, isSelected)
{
    const classSelected = isSelected ? 'mtt-tab-selected' : '';
    const classHidden = list.hidden ? 'mtt-tab-hidden' : '';
    const classPublished = list.published ? 'mtt-list-published' : '';
    const liId = list.id == -1 ? 'list_all' : 'list_' + list.id;
    return `<li id="${liId}" class="mtt-tab ${classSelected} ${classHidden} ${classPublished}" data-id="${list.id}">` +
           '<a href="' + mtt.urlForList(list) + '" title="' + list.name + '">'+
             '<div class="title-block"><span class="counter hidden"></span>'+
             '<span class="title">' + list.name + '</span></div>' +
             '<div class="list-action mtt-img-button"><span></span></div>'+
           '</a></li>';
}

function getCurrentListAccessMode()
{
    if (!flag.foreignUser)
        return 'owner';
    if (flag.isLogged && curList && curList.id && curList.id != -1 && parseInt(curList.published) === 2)
        return 'create';
    return 'read';
}

function isTaskEditable(item)
{
    if (!item)
        return false;
    if (flag.accessMode === 'owner')
        return true;
    return flag.accessMode === 'create'
        && flag.isLogged
        && mtt.options.me != ''
        && item.authorUsername == mtt.options.me;
}

function applyListAccessUI(mode)
{
    flag.accessMode = mode;
    flag.readOnly = (mode === 'read');
    flag.canManageList = (mode === 'owner');
    flag.canCreateTasks = (mode === 'owner' || mode === 'create');
    flag.canSelectTasks = (mode === 'owner');

    $('#mtt')
        .toggleClass('readonly', flag.readOnly)
        .toggleClass('create-access', mode === 'create')
        .toggleClass('foreign-user', flag.foreignUser);

    const ownerOnly = flag.canManageList;
    const ownerOnlySelector = '#btnRenameList,#btnDeleteList,#btnClearCompleted,#btnAccessMode,#btnHideList';
    $(ownerOnlySelector).toggle(ownerOnly);
    $('#btnHideList').next().toggle(ownerOnly); //delimiter
    $('.mtt-tabs-new-button').toggle(ownerOnly);
    $('#seltasksbtn').toggle(flag.canSelectTasks);
    $('#sortByHand').toggle(ownerOnly);
    $('#taskedit_prio_row,#taskedit_duedate_row,#taskedit_tags_row').toggle(ownerOnly);

    if (!flag.canSelectTasks && $('#mtt').is('.select-tasks')) {
        switchSelectTasksMode(false);
    }
}

function prepareTaskStr(item, noteExp)
{
    return '<li id="taskrow_'+item.id+'" ' + 'data-id="'+item.id + '" class="task-row ' + (item.compl?'task-completed ':'') + item.dueClass + (item.note!=''?' task-has-note':'') +
                ((curList.showNotes && item.note != '') || noteExp ? ' task-expanded' : '') + prepareDomClassOfTags(item.tags_ids) + '">' +
                    prepareTaskBlocks(item) + "</li>\n";
};
mtt.prepareTaskStr = prepareTaskStr;

function prepareTaskBlocks(item)
{
    const id = item.id;
    let markdown = '';
    if (mtt.options.markdown == true) markdown = 'markdown-note';
    const editable = isTaskEditable(item);
    const multiselect = flag.canSelectTasks
        ? `<div class="task-multiselect mtt-show-on-select-tasks"><label><input type="checkbox" name="seltask" class="mtt-multi-task" value="${id}"><label></div>`
        : '';
    const dateHtml = '<div class="task-date">' + prepareInlineDate(item) + '</div>';
    // In "show date inline" mode the date belongs to the title line.
    const dateInlineMode = mtt.options.showdateInline ? true : false;
    return '' +
        '<div class="task-block">' +
            '<div class="task-left">' +
                multiselect +
                '<div class="task-toggle mtt-hide-on-select-tasks"></div>' +
                '<label class="mtt-hide-on-select-tasks"><input type="checkbox" '+(!editable?'disabled="disabled"':'')+(item.compl?'checked="checked"':'')+' class="mtt-complete-btn"></label>' +
            "</div>\n" +

            '<div class="task-middle">' +
                '<div class="task-middle-top">' +
                    '<div class="task-through">' +
                        preparePrio(item.prio,id) +
                        '<span class="task-title">' + prepareTaskTitleInlineHtml(item.title) + '</span> ' +
                        (curList.id == -1 ? prepareListNameInline(item) : '') +
                        '<span class="task-tags">' + prepareTagsStr(item) + '</span>' +
                        (dateInlineMode ? dateHtml : '') +
                    '</div>' +
                    '<div class="task-through-right">' + prepareDueDate(item) + "</div>" +
                '</div>' +
                (dateInlineMode ? '' : '<div class="task-middle-bottom">' + dateHtml + '</div>') +
            "</div>" +

            (editable ? '<div class="task-actions"><div class="taskactionbtn"></div></div>' : '') +
        '</div>' +

        '<div class="task-note-block">' +
            '<div id="tasknote' + id + '" class="task-note ' + markdown + '">' + prepareTaskNoteInlineHtml(item.note, item.noteText) + '</div>' +
        '</div>';
};
mtt.prepareTaskBlocks = prepareTaskBlocks;

function prepareTaskTitleInlineHtml(s)
{
    // Task title is already escaped on back-end
    return s;
}
mtt.prepareTaskTitleInlineHtml = prepareTaskTitleInlineHtml;

function prepareListNameInline(item)
{
    // Used in AllTasks list
    // List name is already escaped on back-end
    return '<span class="task-listname">'+ item.listName +'</span>';
}
mtt.prepareListNameInline = prepareListNameInline;

function prepareTaskNoteInlineHtml(s, rawText)
{
    // Task note is already escaped on back-end
    return s;
};
mtt.prepareTaskNoteInlineHtml = prepareTaskNoteInlineHtml;

function preparePrio(prio,id)
{
    var cl =''; var v = '';
    if(prio < 0) { cl = 'prio-neg prio-neg-'+Math.abs(prio); v = '&#8722;'+Math.abs(prio); }    // &#8722; = &minus; = −
    else if(prio > 0) { cl = 'prio-pos prio-pos-'+prio; v = '+'+prio; }
    else { cl = 'prio-zero'; v = '&#177;0'; }                                                   // &#177; = &plusmn; = ±
    return '<span class="task-prio '+cl+'">'+v+'</span>';
};
mtt.preparePrio = preparePrio;

function prepareTagsStr(item, delimiter = ', ')
{
    if (!item.tags || item.tags == '') return '';
    let a = item.tags.split(',');
    if (!a.length) return '';
    const b = item.tags_ids.split(',')
    for (let i in a) {
        // tag is escaped
        a[i] = '<span class="tag" data-tag="'+a[i]+'" data-tag-id="'+b[i]+'">'+a[i]+'</span>';
    }
    return a.join(delimiter);
};
mtt.prepareTagsStr = prepareTagsStr;

function prepareDomClassOfTags(ids)
{
    if(!ids || ids == '') return '';
    var a = ids.split(',');
    if(!a.length) return '';
    for(var i in a) {
        a[i] = 'tag-id-'+a[i];
    }
    return ' '+a.join(' ');
};
mtt.prepareDomClassOfTags = prepareDomClassOfTags;

function prepareDueDate(item)
{
    if(!item.duedate) return '';
    return '<span class="duedate" title="'+item.dueTitle+'">'+item.dueStr+'</span>';
};
mtt.prepareDueDate = prepareDueDate;

function prepareInlineDate(item)
{
    let inlineDate = item.dateInlineTitle;
    let title = item.dateFull;
    if (item.compl) {
        inlineDate = item.dateCompletedInlineTitle;
        title = item.dateCompletedFull;
    }
    else if ( item.isEdited && (curList.sort == 4 || curList.sort == 104) ) {
        inlineDate = item.dateEditedInlineTitle;
        title = item.dateEditedFull;
    }
    return `<span class="task-id">#${item.id}</span> <span class="task-author">${item.authorUsername}</span> <span title="${title}">${inlineDate}</span>`;
}
mtt.prepareInlineDate = prepareInlineDate;


function refreshPagination(json)
{
    if (json === null) {
        $("#pagination>ul").html('');
        $("#pagination").hide();
        return;
    }
    const totalItems = parseInt(json.pagination_total ?? 0);
    const limit = parseInt(json.pagination_limit ?? 0);
    const page = parseInt(json.pagination_page ?? 0);
    if (limit === 0 || page < 1) {
        $("#pagination>ul").html('');
        $("#pagination").hide();
        return;
    }
    taskCnt.total = totalItems;
    const totalPages = pagination.totalPages =  Math.ceil(totalItems / limit); // || 1;
    const pages = [];
    if (totalPages <= 9) {
        for (let i = 1; i <= totalPages; i++) {
            pages.push(i);
        }
    }
    else {
        if (page <= 5) {
            for (let i = 1; i <= 7; i++) {
                pages.push(i);
            }
            pages.push('skip');
            pages.push(totalPages - 1);
            pages.push(totalPages);
        }
        else if (page >= totalPages - 4) {
            pages.push(1);
            pages.push(2);
            pages.push('skip');
            for (let i = totalPages - 6; i <= totalPages; i++) {
                pages.push(i);
            }
        }
        else {
            pages.push(1);
            pages.push(2);
            pages.push('skip');
            let endCenter = page + 2;
            for (let i = page - 2; i <= endCenter; i++) {
                pages.push(i);
            }
            pages.push('skip');
            pages.push(totalPages - 1);
            pages.push(totalPages);
        }
    }
    let html = '';
    for (let i of pages) {
        if (i === 'skip') {
            html += `<li>...</li>`;
        }
        else {
            const isCurrent = i === page ? 'current' : '';
            html += `<li class='page ${isCurrent}' data-page='${i}'>${i}</li>`;
        }
    }
    html += '';
    $('#pagination>ul').html(html);
    let sel = '';
    let found = false;
    for (let i of [10, 20, 30, 50, 1000]) {
        const title = (i === 1000 && totalItems <= 1000) ? "&infin;" : i;
        if (limit == i) {
            found = true;
            sel += `<option value="${i}" selected="selected">${title}</option>`;
        }
        else  {
            sel += `<option value="${i}">${title}</option>`;
        }
    }
    if (!found) {
        const title = (limit === -1) ? "No limit" : limit;
        sel += `<option value="${limit}" selected="selected">${title}</option>`;
    }
    $('#pagination>select').html(sel);
    $('#pagination').show();
}


function submitNewTask(form)
{
    if (form.task.value == '' || !flag.canCreateTasks) return false;
    mtt.db.request('newTask', { list:curList.id, title: form.task.value, tag:mtt.filter.getTags() }, function(json){
        if (!json.total) {
            return;
        }
        form.task.value = '';
        const item = json.list[0];
        loadTasks({ isPagination:1, afterShow: () => {
            if (mtt.pages.curPageId() !== 'tasks') return;
            if (taskList[item.id])
                $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.newTaskFlashColor}, 'normal');
        }});
    });
    flag.tagsChanged = true;
    return false;
};


function setTaskPrio(id, prio)
{
    mtt.db.request('setTaskPriority', {id:id, priority:prio}, function(json) {
        if (!json.total) {
            return;
        }
        const item = json.list[0];
        loadTasks({ isPagination:1, afterShow: () => {
            if (mtt.pages.curPageId() !== 'tasks') return;
            if (taskList[item.id]) $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.editTaskFlashColor}, 'normal');
        }});
    });
};

function setSort(v, init)
{
    if (v < 0 || (v > 5 && v < 100) || v > 105) {
        return;
    }
    curList.sort = v;
    loadTasks({ saveSort: flag.canManageList ? 1 : 0 });
};


function updateSortUI(v)
{
    const up = '△'; //↑
    const down = '▽'; //↓
    function _updateSortUI(selector, icon, title) {
        $(selector).addClass('mtt-item-checked').children('.mtt-sort-direction').text(icon);
        $('#sortmenubtn .title').text(icon + ' ' + title);
    }
    $('#sortmenucontainer .sort-item').removeClass('mtt-item-checked').children('.mtt-sort-direction').text('');
    if (v == 0 || v == 100) {
        _updateSortUI('#sortByHand', v==0 ? down : up, mtt.lang.get('sortShortByHand'));
    }
    else if(v==1 || v==101) {
        _updateSortUI('#sortByPrio', v==1 ? down : up, mtt.lang.get('sortShortByPriority'));
    }
    else if(v==2 || v==102) {
        _updateSortUI('#sortByDueDate', v==2 ? up : down, mtt.lang.get('sortShortByDueDate'));
    }
    else if(v==3 || v==103) {
        _updateSortUI('#sortByDateCreated', v==3 ? up : down, mtt.lang.get('sortShortByDateCreated'));
    }
    else if(v==4 || v==104) {
        _updateSortUI('#sortByDateModified', v==4 ? up : down, mtt.lang.get('sortShortByDateModified'));
    }
    else if(v==5 || v==105) {
        _updateSortUI('#sortByTitle', v==5 ? up : down, mtt.lang.get('sortShortByTitle'));
    }
    else {
        $('#sortmenubtn .title').text(mtt.lang.get('sortShort'));
        return;
    }

    curList.sort = v;
    if ( (v == 0 || v == 100) && flag.canManageList && curList.id !== -1) $("#tasklist").sortable('enable');
    else $("#tasklist").sortable('disable');
};


function changeTaskCnt(task, dir, old)
{
    if(dir > 0) dir = 1;
    else if(dir < 0) dir = -1;
    if(dir == 0 && old != null && task.dueClass != old.dueClass) //on saveTask
    {
        if(old.dueClass != '') taskCnt[old.dueClass]--;
        if(task.dueClass != '') taskCnt[task.dueClass]++;
    }
    else if(dir == 0 && old == null) //on comleteTask
    {
        if(!curList.showCompl && task.compl) taskCnt.total--;
        if(task.dueClass != '') taskCnt[task.dueClass] += task.compl ? -1 : 1;
    }
    if(dir != 0) {
        if(task.dueClass != '' && !task.compl) taskCnt[task.dueClass] += dir;
        taskCnt.total += dir;
        taskCnt.totalOnPage += dir;
    }
};

function refreshTaskCnt()
{
    if (filter.due === 'past' || filter.due === 'today' || filter.due === 'soon')
        $('#taskview .btnstr').text(mtt.lang.get('f_'+filter.due));
    else
        $('#taskview .btnstr').text(mtt.lang.get('tasks'));
    $('#total').text(taskCnt.total);
};


function switchSelectTasksMode(onoff)
{
    if (typeof onoff === 'undefined') {
        // toggle
        onoff = ! $('#mtt').is('.select-tasks');
    }
    if (onoff && !flag.canSelectTasks)
        return;
    if (onoff) {
        refreshSelectedTasksCnt();
        toggleAllNotes(0);
        $('#mtt').addClass('select-tasks');
    }
    else {
        $('#mtt').removeClass('select-tasks');
        $('#tasklist input.mtt-multi-task').prop('checked', false);
    }
}

function selectedTasks()
{
    const ids = [];
    if (!$('#mtt').is('.select-tasks')) return ids;
    $('#tasklist input.mtt-multi-task').each(function(){
        if (this.checked) {
            ids.push(this.value);
        }
    })
    return ids;
}

function refreshSelectedTasksCnt()
{
    const count = selectedTasks().length;
    const title = mtt.lang.get('selectedOf').replace('%1', count).replace('%2', taskCnt.totalOnPage);
    $('#total_selected').text(title);
    if (count > 0) $('#mtt').addClass('select-tasks-some');
    else $('#mtt').removeClass('select-tasks-some');
    if (count === 0) $('#seltask_all').prop('checked', false).prop('indeterminate', false);
    else if (count === taskCnt.totalOnPage) $('#seltask_all').prop('checked', true).prop('indeterminate', false);
    else $('#seltask_all').prop('checked', true).prop('indeterminate', true);
}

function stateSelectedTasks(isSelected)
{
    $('#tasklist input.mtt-multi-task').each(function(){
        this.checked = isSelected ? true : false;
    });
    refreshSelectedTasksCnt();
}

function loadSelTasksTags(callback)
{
    // let listId = curList.id;
    // if (flag.showTagsFromAllLists) {
    //     listId = -1;
    // }
    selTasksTagsList = [];
    $('#seltaskstagscontent').html('');

    mtt.db.request('tagCloud', {list:-1, username:mtt.options.username}, function(json){
        if (!parseInt(json.total)) selTasksTagsList = [];
        else selTasksTagsList = json.items;
        callback();
    });
}

function updateSelTasksTagsAllListsCheckbox()
{
    const el = document.getElementById('seltaskstagsAllLists');
    if (!el) {
        return;
    }
    if (flag.readOnly) {
        el.checked = false;
        el.disabled = true;
    }
    else if (curList.id == -1) {
        el.checked = true;
        el.disabled = true;
    }
    else {
        el.checked = flag.showTagsFromAllLists;
        el.disabled = false;
    }
}

function commonTagIdsForSelectedTasks()
{
    const ids = selectedTasks();
    let common = null;
    for (const id of ids) {
        const item = taskList[id];
        const itemIds = (item && item.tags_ids) ? item.tags_ids.split(',') : [];
        const set = new Set(itemIds.filter(v => v !== ''));
        if (common === null) common = set;
        else common = new Set([...common].filter(v => set.has(v)));
    }
    return common ?? new Set();
}

function renderSelTasksTags()
{
    const common = commonTagIdsForSelectedTasks();
    const searchEl = document.getElementById('seltaskstagsSearch');
    const filter = searchEl ? searchEl.value.toLocaleLowerCase() : '';
    let content = '';
    for (const item of selTasksTagsList) {
        if (filter !== '' && item.tagText.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .toLocaleLowerCase().search(filter) === -1) {
            continue;
        }
        const checked = common.has(String(item.id));
        // item.tag is escaped with htmlspecialchars()
        content += `<li data-tag-id="${item.id}"${checked ? ' class="mtt-item-checked"' : ''}>` +
                   `<div class="menu-icon"></div>${item.tag}</li>`;
    }
    if (content === '') {
        content = `<li class="mtt-item-disabled">${mtt.lang.get('noTags')}</li>`;
    }
    $('#seltaskstagscontent').html(content);
}

function updateTaskRowTags(item)
{
    taskList[item.id] = item;
    const $row = $('#taskrow_'+item.id);
    if (!$row.length) {
        return;
    }
    $row.find('.task-tags').html(prepareTagsStr(item));
    $row.removeClass(function(index, className){
        return (className.match(/(^|\s)tag-id-\S+/g) || []).join(' ');
    });
    const classes = prepareDomClassOfTags(item.tags_ids).trim();
    if (classes) {
        $row.addClass(classes);
    }
}

function toggleAllNotes(show, event)
{
    for (let id in taskList)
    {
        if (taskList[id].note == '') continue;
        if (show) $('#taskrow_'+id).addClass('task-expanded');
        else $('#taskrow_'+id).removeClass('task-expanded');
    }
    curList.showNotes = show;
    if (mtt.options.saveShowNotes || (event && (event.metaKey || event.ctrlKey)) ) {
        mtt.db.request('setShowNotesInList', {list:curList.id, shownotes:show}, function(json){});
    }
};


function tabSelect(elementOrId)
{
    let id;
    if (typeof elementOrId == 'number') id = elementOrId;
    else if(typeof elementOrId == 'string') id = parseInt(elementOrId);
    else {
        id = $(elementOrId).attr('id');
        if (!id) return;
        id = id.split('_', 2)[1];
        if (id === 'all') id = -1;
    }

    if ( !tabLists.exists(id) ) {
        $('#tasks_info .v').text(mtt.lang.get('listNotFound'))
        $('#tasks_info').show();
        $('.mtt-need-list').addClass('mtt-item-disabled');
        return;
    }
    else {
        $('#tasks_info').hide();
        $('.mtt-need-list').removeClass('mtt-item-disabled');
        $('#mtt').removeClass('no-list-selected');
    }
    switchSelectTasksMode(false);

    const prevList = curList;
    curList = tabLists.get(id);
    applyListAccessUI(getCurrentListAccessMode());

    $('#lists .mtt-tab-selected').removeClass('mtt-tab-selected');

    if (id == -1) {
        $('#list_all').addClass('mtt-tab-selected').removeClass('mtt-tab-hidden');
        $('#listmenucontainer .mtt-need-real-list').addClass('mtt-item-hidden');
        $('#sortmenucontainer .mtt-need-real-list').addClass('mtt-item-hidden');
    }
    else {
        $('#list_'+id).addClass('mtt-tab-selected').removeClass('mtt-tab-hidden');
        $('#listmenucontainer .mtt-need-real-list').removeClass('mtt-item-hidden');
        $('#sortmenucontainer .mtt-need-real-list').removeClass('mtt-item-hidden');
    }

    if (prevList.id != id) {
        if (id == -1) $('#mtt').addClass('show-all-tasks');
        else $('#mtt').removeClass('show-all-tasks');
        if (filter.search != '') liveSearchToggle(0, 1);
        mtt.doAction('listSelected', {
            'list': curList,
            'prevList':prevList
        });
    }
    const newTitle = curList.nameText + ' - ' + mtt.options.title;
    const isFirstLoad = flag.firstLoad;
    //replaceHistoryState( 'list', { list:id }, mtt.urlForList(curList), newTitle );
    updateHistoryState( { list:id }, mtt.urlForList(curList, isFirstLoad), newTitle );
    if (!flag.readOnly) {
        setLocalStorageItem('lastList', ''+id);
    }

    // Unhide
    if (curList.hidden && flag.readOnly != true) {
        const lastVisible = tabLists.lastVisibleId();
        curList.hidden = false;
        if (lastVisible) {
            $('#list_'+curList.id) .detach().insertAfter('#list_'+lastVisible);
        }
        const order = tabLists.updateOrder();
        mtt.db.request('setHideList', {list:curList.id, hide:0, order:order});
        mtt.doAction('listHidden', curList);
    }
    flag.tagsChanged = true;
    if (!isFirstLoad) {
        cancelTagFilter(0, 1);
    }
    filter.due = '';

    if (isFirstLoad && filter.search != '') {
        $('#search').val(filter.search);
        $('#search_close').show();
        searchTasks(true);
    }
    else {
        filter.search = '';
        loadTasks({clearTasklist:1});
    }
};



function listMenu(el)
{
    if (!mtt.menus.listMenu)
        mtt.menus.listMenu = new mttMenu('listmenucontainer', {onclick:listMenuClick, onhover:listMenuHover});
    mtt.menus.listMenu.show(el);
};

function listMenuClick(el, menu)
{
    if(!el.id) return;
    switch(el.id) {
        case 'btnAddList': addList(); break;
        case 'btnRenameList': renameCurList(); break;
        case 'btnDeleteList': deleteCurList(); break;
        case 'listaccess_0': publishCurList(0); break;
        case 'listaccess_1': publishCurList(1); break;
        case 'listaccess_2': publishCurList(2); break;
        case 'btnFeedKey': enableFeedKeyInCurList(); break;
        case 'btnShowFeedKey': showFeedKeyInCurList(); break;
        case 'btnHideList': hideList(curList.id); break;
        case 'btnExportCSV': return true;
        case 'btnExportICAL': return true;
        case 'btnRssFeed': return true;
        case 'btnShowCompleted': showCompletedToggle(); break;
        case 'btnClearCompleted': clearCompleted(); break;
    }
    return false;
};

function listMenuHover(el, menu)
{
    if(!el.id) return;
    switch(el.id) {
        case 'btnExportCSV': $('#'+el.id+'>a').attr('href', mtt.urlForExport('csv')) ; break;
        case 'btnExportICAL': $('#'+el.id+'>a').attr('href', mtt.urlForExport('ical')) ; break;
        case 'btnRssFeed': $('#'+el.id+'>a').attr('href', mtt.urlForFeed()) ; break;
    }
}

function deleteTask(id)
{
    mttConfirm( mtt.lang.get('confirmDelete'), function()
    {
        flag.tagsChanged = true;
        mtt.db.request('deleteTask', {id:id}, function(json){
            if (!json.total) {
                return;
            }
            $('#taskrow_'+id).effect("highlight", {color:mtt.theme.deleteTaskFlashColor}, 'normal', function(){ $(this).remove() });
            delete taskList[id];
            changeTaskCnt
            taskCnt.total--;
            taskCnt.totalOnPage--;
            refreshTaskCnt();
            loadTasks({ isPagination: 1 });
        });
    })
    return false;
};

function completeTask(id, el)
{
    if (!taskList[id]) return; //click on already removed from the list while anim. effect
    //$('#tasklist input[type=checkbox]').attr('disabled', true);
    const compl = el.checked ? 1 : 0;
    mtt.db.request('completeTask', {id:id, compl:compl, list:curList.id}, function(json) {
        if (!json.total) {
            return;
        }
        const item = json.list[0];
        taskList[id] = item;
        loadTasks({ isPagination:1, afterShow: () => {
            if (mtt.pages.curPageId() !== 'tasks') return;
            if (taskList[item.id]) $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.editTaskFlashColor}, 'normal');
        }});
    });
    return false;
};


function fillTaskViewer(id)
{
    const item = taskList[id];
    if (!item) return false;
    $('#page_taskviewer').attr('data-id', item.id);
    $('#taskviewer_id').text('#' + item.id).attr('href', mtt.urlForTask(item.id));
    $('#page_taskviewer .title').html(item.title);
    $('#page_taskviewer .task-note').html(item.note);
    $('#page_taskviewer .prio .content').html(preparePrio(item.prio,item.id));
    $('#page_taskviewer .due .content').html(item.duedate);
    $('#page_taskviewer .tags .content').html(prepareTagsStr(item, ''));
    $('#page_taskviewer .list .content').text(curList.id == -1 ? item.listName : curList.name);
    $('#taskviewer_edit_btn').toggle(isTaskEditable(item));
    if (item.note == '') {
        $('#page_taskviewer').addClass('no-note');
    }
    else {
        $('#page_taskviewer').removeClass('no-note');
    }
    return item;
}

function viewTask(id)
{
    const item = fillTaskViewer(id);
    if (!item) return;
    switchSelectTasksMode(false);
    mtt.pageSet('taskviewer');
    const hash = '#list/' + (curList.id == -1 ? 'alltasks' : curList.id) + '/task/' + item.id;
    updateHistoryState({ task: item.id, list: item.listId }, hash, item.titleText + ' - ' + curList.nameText + ' - ' + mtt.options.title);
}


function editTask(id)
{
    var item = taskList[id];
    if(!item || !isTaskEditable(item)) return false;
    // no need to clear form
    var form = document.getElementById('taskedit_form');
    form.task.value = item.titleText;
    form.note.value = item.noteText;
    form.id.value = item.id;
    form.tags.value = dehtml(item.tags).split(',').join(', ');
    form.duedate.value = item.duedate;
    form.prio.value = item.prio;
    $('#taskedit_id').text('#' + item.id).attr('href', mtt.urlForTask(item.id));
    $('#taskedit_info .date-created-value').text(item.date).attr('title', item.dateFull);;
    if (item.isEdited && !item.compl) {
        $('#taskedit_info .date-edited-value').text(item.dateEdited).attr('title', item.dateEditedFull);
        $('#taskedit_info .date-edited').show()
    }
    else {
        $('#taskedit_info .date-edited').hide();
    }
    if (item.compl) {
        $('#taskedit_info .date-completed-value').text(item.dateCompleted).attr('title', item.dateCompletedFull);;
        $('#taskedit_info .date-completed').show()
    }
    else {
        $('#taskedit_info .date-completed').hide();
    }
    showEditForm();
    return false;
};

function clearEditForm()
{
    var form = document.getElementById('taskedit_form');
    form.task.value = '';
    form.note.value = '';
    form.tags.value = '';
    form.duedate.value = '';
    form.prio.value = '0';
    form.id.value = '';
};

function showEditForm(isAdd)
{
    if (isAdd && !flag.canCreateTasks)
        return false;
    switchSelectTasksMode(false);
    let form = document.getElementById('taskedit_form');
    $('#taskedit_prio_row,#taskedit_duedate_row,#taskedit_tags_row').toggle(flag.canManageList);
    if (isAdd)
    {
        clearEditForm();
        $('#page_taskedit').removeClass('mtt-inedit').addClass('mtt-inadd');
        form.isadd.value = 1;
        if (mtt.options.autotag) form.tags.value = mtt.filter.getTags();
        if ($('#task').val() != '')
        {
            mtt.db.request('parseTaskStr', { list:curList.id, title:$('#task').val(), tag:mtt.filter.getTags() }, function(json){
                if(!json) return;
                form.task.value = json.title
                form.tags.value = (form.tags.value != '') ? form.tags.value +', '+ json.tags : json.tags;
                form.prio.value = json.prio;
                form.duedate.value = json.duedate;
                $('#task').val('');

            });
        }
    }
    else {
        $('#page_taskedit').removeClass('mtt-inadd').addClass('mtt-inedit');
        form.isadd.value = 0;
    }
    $(document).on('keydown.mttback', function(event) {
        if (event.keyCode == 27) { //Esc pressed
            mtt.pageBack(true);
        }
    });

    flag.editFormChanged = false;
    toggleNotePreview(0);
    $('#taskedit_note_preview').empty();
    mtt.pageSet('taskedit');
    toggleEditAllTags(flag.showAllTagsInEditor);
    if (isAdd) form.elements.task.focus();
};

function saveTask(form)
{
    $("#edittags").autocomplete('close');
    if (flag.readOnly)
        return false;
    if (form.isadd.value != 0)
        return submitFullTask(form);

    const oldItem = taskList[form.id.value];
    if (oldItem && !isTaskEditable(oldItem))
        return false;
    let duedate = $("#duedate").datepicker('getDate');
    if (duedate) {
        duedate = duedate.getFullYear() + '-' + (duedate.getMonth() + 1) + '-' + duedate.getDate();
    }

    mtt.db.request( 'editTask', {
            id: form.id.value, title: form.task.value, note: form.note.value,
            prio: form.prio.value, tags: form.tags.value, duedate: duedate
        },
        function(json) {
            if (!json.total) {
                return;
            }
            const item = json.list[0];
            if (item.listName === '' || item.listName === undefined) {
                item.listName = oldItem.listName;
            }
            taskList[item.id] = item;
            if (mtt.pages.prevPageId() === 'taskviewer') {
                fillTaskViewer(item.id);
            }
            mtt.pageBack(); //back to list or viewer
            loadTasks({ isPagination:1, afterShow: () => {
                if (mtt.pages.curPageId() !== 'tasks') return;
                if (taskList[item.id]) $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.editTaskFlashColor}, 'normal');
                //else $('#tasklist').effect("highlight", {color:mtt.theme.editTaskFlashColor}, 'fast');
            }});
    });
    flag.tagsChanged = true;
    return false;
};

function toggleNotePreview(show)
{
    const $preview = $('#taskedit_note_preview');
    if (show) {
        const note = document.getElementById('taskedit_form').note.value;
        $('#taskedit_note_preview_btn').hide();
        $('#taskedit_note_edit_btn').show();
        $('#taskedit_note_editor').hide();
        $preview.show();
        if (note == '') {
            $preview.text(mtt.lang.get('no_note'));
            return;
        }
        const reqId = ++flag.notePreviewSeq;
        mtt.db.request('previewNote', { note: note }, function(json) {
            // ignore outdated responses and responses after leaving the preview mode
            if (reqId !== flag.notePreviewSeq) return;
            if (!json || typeof json.html !== 'string') return;
            $preview.html(json.html);
        });
    }
    else {
        flag.notePreviewSeq++; // invalidate a pending request
        $('#taskedit_note_preview_btn').show();
        $('#taskedit_note_edit_btn').hide();
        $('#taskedit_note_editor').show();
        $preview.hide();
    }
}


function toggleEditAllTags(show)
{
    flag.showAllTagsInEditor = !!show;
    $('#alltags').hide();
    if (show && !flag.canManageList) {
        // Tags are available to the list owner only
        flag.showAllTagsInEditor = false;
        return;
    }
    if (show)
    {
        const taskId = document.getElementById('taskedit_form').id.value;
        if (curList.id == -1 && taskId != '') {
            loadTags(taskList[taskId].listId, fillEditAllTags);
        }
        else if (flag.tagsChanged)
            loadTags(curList.id, fillEditAllTags);
        else
            fillEditAllTags();
        showhide($('#alltags_hide'), $('#alltags_show'));
    }
    else {
        showhide($('#alltags_show'), $('#alltags_hide'))
    }
};

function fillEditAllTags()
{
    const a = [];
    tagsList.forEach( (item) => {
        a.push('<span class="tag" data-tag="' + item.tag +'">' + item.tag + '</span>');
    });
    const content = (a.length == 0)  ?  mtt.lang.get('noTags')  :  a.join('');
    $('#alltags').html(content);
    $('#alltags').show();
};

function addEditTag(tag)
{
    var v = $('#edittags').val();
    if(v == '') {
        $('#edittags').val(tag);
        return;
    }
    var r = v.search(new RegExp('(^|,)\\s*'+tag+'\\s*(,|$)'));
    if(r < 0) $('#edittags').val(v+', '+tag);
};

function loadTags(listId, callback)
{
    if (flag.showTagsFromAllLists)
        listId = -1;
    mtt.db.request('tagCloud', {list:listId, username:mtt.options.username}, function(json){
        if (!parseInt(json.total)) tagsList = [];
        else tagsList = json.items;
        flag.tagsChanged = false;
        mtt.doAction('tagsLoaded', tagsList);
        setTagcloudContent(tagsList);
        callback();
    });
};

function setTagcloudContent(tags, isFiltered = false)
{
    let cloud = '';
    tags.forEach( item => {
        // item.tag is escaped with htmlspecialchars()
        cloud += ` <span class="tag" data-tag="${item.tag}" data-tag-id="${item.id}">${item.tag}</span>`;
    });
    if (cloud == '') {
        cloud = mtt.lang.get('noTags');
    }
    else if (!isFiltered) {
        cloud = `<span class="tag special-no-tags" data-tag="^"  data-tag-id="-1">${mtt.lang.get('withoutTags')}</span>` +
                `<span class="tag special-any-tag" data-tag="^^" data-tag-id="-2">${mtt.lang.get('withAnyTag')}</span>` + cloud;
    }
    $('#tagcloudcontent').html(cloud)
}

function cancelTagFilter(tagId, dontLoadTasks)
{
    if (tagId)
        mtt.filter.cancelTag(tagId);
    else
        mtt.filter.clear();
    replaceHistoryUrl(mtt.urlForList(curList, true));
    if (dontLoadTasks==null || !dontLoadTasks)
        loadTasks();
};

function addFilterTag(tag, tagId, exclude)
{
    if (!mtt.filter.addTag(tagId, tag, exclude))
        return false;
    replaceHistoryUrl(mtt.urlForList(curList, true));
    loadTasks();
};

function searchTags()
{
    const filter = document.getElementById('tagcloudSearch').value.toLocaleLowerCase();
    if (filter === '') {
        setTagcloudContent(tagsList);
        return;
    }
    const filtered = [];
    tagsList.forEach( item => {
        if (item.tagText.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase().search(filter) === -1)
            return;
        filtered.push(item);
    });
    setTagcloudContent(filtered, true);
}

function liveSearchToggle(toSearch, dontLoad)
{
    if(toSearch)
    {
        $('#search').focus();
    }
    else
    {
        if($('#search').val() != '') {
            filter.search = '';
            $('#search').val('');
            $('#searchbarkeyword').text('');
            $('#searchbar').hide();
            $('#search_close').hide();
            if (!dontLoad) {
                replaceHistoryUrl(mtt.urlForList(curList, true));
                loadTasks();
            }
        }

        $('#search').blur();
    }
};

function searchTasks(force)
{
    const newkeyword = $('#search').val();
    if (newkeyword == filter.search && !force)
        return false;
    filter.search = newkeyword;
    if (filter.search != '') {
        $('#searchbarkeyword').text(filter.search);
        $('#searchbar').fadeIn('fast');
    }
    else
        $('#searchbar').fadeOut('fast');
    replaceHistoryUrl(mtt.urlForList(curList, true));
    loadTasks();
    return false;
};


function submitFullTask(form)
{
    if (flag.readOnly || !flag.canCreateTasks) return false;

    let duedate = $("#duedate").datepicker('getDate');
    if (duedate) {
        duedate = duedate.getFullYear() + '-' + (duedate.getMonth() + 1) + '-' + duedate.getDate();
    }

    mtt.db.request( 'fullNewTask',
        {
            list: curList.id,
            tag: mtt.filter.getTags(),
            title: form.task.value,
            note: form.note.value,
            prio: form.prio.value,
            tags: form.tags.value,
            duedate: duedate
        },
        function(json) {
            if (!json.total) {
                return;
            }
            form.task.value = '';
            const item = json.list[0];
            //curList.lastTaskCreatedTime = item.dateInt;
            mtt.pageBack();
            loadTasks({ isPagination:1, afterShow: () => {
                if (mtt.pages.curPageId() !== 'tasks') return;
                if (taskList[item.id])
                    $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.newTaskFlashColor}, 'normal');
            }});
        }
    );

    flag.tagsChanged = true;
    return false;
};


function sortMenuClick(el, menu)
{
    if (!el.id)
        return;

    switch(el.id) {
        case 'sortByHand': setSort(curList.sort==0 ? 100 : 0); break;
        case 'sortByPrio': setSort(curList.sort==1 ? 101 : 1); break;
        case 'sortByDueDate': setSort(curList.sort==2 ? 102 : 2); break;
        case 'sortByDateCreated': setSort(curList.sort==103 ? 3 : 103); break;
        case 'sortByDateModified': setSort(curList.sort==104 ? 4 : 104); break;
        case 'sortByTitle': setSort(curList.sort==5 ? 105 : 5); break;
    }
    return false;
};

function selectedTasksActionClick(el, menu)
{
    if (!el.id)
        return;
    let id = el.id, listId = null;
    const a = id.split(':');
    if(a.length === 2) {
        id = a[0];
        listId = a[1];
    }
    switch (id) {
        case 'seltasks_complete': markSelectedTasks(1); break;
        case 'seltasks_reopen':   markSelectedTasks(0); break;
        case 'seltasks_delete': deleteSelectedTasks(); break;
        case 'cmenu_list':
            if (menu.$caller && menu.$caller.attr('id') === 'seltasks_move') moveSelectedTasksToList(listId);
            break;
        case 'cmenu_copylist':
            if (menu.$caller && menu.$caller.attr('id') === 'seltasks_copy') copySelectedTasksToList(listId);
            break;
    }
    return false;
}

function markSelectedTasks(completed)
{
    mtt.db.request('completeTasks', {ids: selectedTasks(), compl: completed}, function(json){
        if (!json.total) {
            return;
        }
        switchSelectTasksMode(false);
        loadTasks({ isPagination:1, afterShow: () => {
            if (mtt.pages.curPageId() !== 'tasks') return;
            for (const item of json.list) {
                if (taskList[item.id])
                    $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.editTaskFlashColor}, 'normal');
            }
        }});
    });
}

function deleteSelectedTasks()
{
    mttConfirm( mtt.lang.get('confirmDeleteMulti'), function()
    {
        flag.tagsChanged = true;
        mtt.db.request('deleteTasks', {ids: selectedTasks()}, function(json){
            if (!json.total) {
                return;
            }
            for (const item of json.list) {
                const id = item.id;
                $('#taskrow_'+id).effect("highlight", {color:mtt.theme.deleteTaskFlashColor}, 'normal', function(){ $(this).remove() })
                delete taskList[id];
                taskCnt.total--;
                taskCnt.totalOnPage--;
            }
            refreshTaskCnt(); // we assume all deleted tasks were visible (under any filters)
            switchSelectTasksMode(false);
            loadTasks({ isPagination: 1 });
        });
    })
    return false;
}

function moveSelectedTasksToList(listId)
{
    mtt.db.request('moveTasks', {ids: selectedTasks(), listId: listId}, function(json){
        if (!json.total) {
            return;
        }
        for (const item of json.list) {
            if (curList.id !== -1) {
                $('#taskrow_'+item.id).fadeOut('fast', function(){ $(this).remove() });
                delete taskList[item.id];
                taskCnt.total--;
                taskCnt.totalOnPage--;
            }
        }
        refreshTaskCnt();
        switchSelectTasksMode(false);
        loadTasks({ isPagination:1, afterShow: () => {
            if (mtt.pages.curPageId() !== 'tasks') return;
            for (const item of json.list) {
                if (taskList[item.id])
                    $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.editTaskFlashColor}, 'normal');
            }
        }});
    });
    flag.tagsChanged = true;
}

function copySelectedTasksToList(listId)
{
    mtt.db.request('copyTasks', {ids: selectedTasks(), listId: listId}, function(json){
        if (!json.total) {
            return;
        }
        flag.tagsChanged = true;
        switchSelectTasksMode(false);
        loadTasks({ isPagination:1, afterShow: () => {
            if (mtt.pages.curPageId() !== 'tasks') return;
            for (const item of json.list) {
                if (taskList[item.id])
                    $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.newTaskFlashColor}, 'normal');
            }
        }});
    });
}


function tasklistSortStart(event, ui)
{
    // remember initial order before sorting
    sortOrder = $(this).sortable('toArray').filter(function(v){ return v != ''; });
};

function tasklistSortUpdated(event, ui)
{
    if (!ui.item || !ui.item[0]) {
        return;
    }
    // DOM is already updated: the dragged row is in its new place
    const li = ui.item[0];
    const id = parseInt(li.dataset.id || li.id.split('_')[1], 10);
    if (!id) {
        return;
    }

    const n = $(this).sortable('toArray').filter(function(v){ return v != ''; });
    if (sortOrder && n.toString() == sortOrder.toString()) {
        return; // nothing has been changed
    }

    // nearest neighbours among draggable (not completed) rows
    const prevLi = ui.item.prevAll('li.task-row:not(.task-completed)').first();
    const nextLi = ui.item.nextAll('li.task-row:not(.task-completed)').first();
    const prevId = prevLi.length ? parseInt(prevLi[0].dataset.id, 10) : 0;
    const nextId = nextLi.length ? parseInt(nextLi[0].dataset.id, 10) : 0;

    // order is ascending by `ow` for sort 0 and descending for sort 100
    const params = { id: id };
    if (curList.sort == 100) {
        // lower row has lesser ow
        if (nextId) params.afterId = nextId;
        else if (prevId) params.beforeId = prevId;
    }
    else {
        // upper row has lesser ow
        if (prevId) params.afterId = prevId;
        else if (nextId) params.beforeId = nextId;
    }
    if (typeof params.afterId === 'undefined' && typeof params.beforeId === 'undefined') {
        return; // no neighbour to be an anchor
    }

    mtt.db.request('changeTaskPosition', params, function(json){
        if (!json || !json.list || !json.list[0]) {
            return;
        }
        const item = json.list[0];
        if (taskList[item.id]) {
            taskList[item.id].ow = item.ow;
        }
    });
};


class mttMenu
{
    isOpen = false;
    submenu = [];
    curSubmenu = null;
    showTimer = null;
    activeItem = null; // li that currently has 'mtt-menu-item-active' class (at most one)
    constructor(container, options)
    {
        this.container = document.getElementById(container);
        this.$container = $(this.container);
        this.options = options || {};
        this.ts = (new Date).getTime();
        this.container.mttmenu = this.ts;

        if (!this.options.hasOwnProperty('isRTL')) {
            this.options.isRTL = ($('body').css('direction') == 'rtl') ? true : false;
        }
        if (!this.options.hasOwnProperty('alignRight')) {
            this.options.alignRight = false;
        }
        if (!this.options.hasOwnProperty('adjustWidth')) {
            this.options.adjustWidth = true;
        }
        if (!this.options.hasOwnProperty('showDelay')) {
            this.options.showDelay = 400; //ms, delay before opening a submenu on hover
        }
        if (!this.options.hasOwnProperty('hideDelay')) {
            this.options.hideDelay = 300; //ms, delay before hiding a submenu after hover leaves it
        }

        this.$container.find('li').click((event) => {
            const r = this.onclick(event.currentTarget, this);
            return (typeof r === 'undefined') ? false : r;
        })
        .each((index, el) => {

            let submenu = 0;
            const $el = $(el);
            if ($el.is('.mtt-menu-indicator'))
            {
                submenu = new mttMenu($el.attr('submenu'), this.options);
                submenu.$caller = $el;
                submenu.parent = this;
                if (this.root) submenu.root = this.root;  //!! be careful with circular references
                else submenu.root = this;
                this.submenu.push(submenu);
                submenu.ts = submenu.container.mttmenu = submenu.root.ts;
            }

            // keep submenu of the item on the li item itself: the delegated hover handler below needs it
            el.mttMenuSubmenu = submenu;
        });

        this.$container.on('mouseenter.mttmenu', 'li', (event) => {
            const el = event.currentTarget;
            if (el.mttMenuSubmenu === undefined) return;
            this.itemHover(el, el.mttMenuSubmenu);
        });
    }

    setActiveItem(li)
    {
        if (this.activeItem === li) return;
        this.clearActiveItem();
        if (li) {
            this.activeItem = li;
            $(li).addClass('mtt-menu-item-active');
        }
    }

    clearActiveItem()
    {
        if (!this.activeItem) return;
        $(this.activeItem).removeClass('mtt-menu-item-active');
        this.activeItem = null;
    }

    itemHover(li, submenu)
    {
        // do not drop highlight of the item which submenu is already opened
        if (this.activeItem !== li) this.clearActiveItem();
        clearTimeout(this.showTimer);

        if (this.hideTimer && this.parent) {
            clearTimeout(this.hideTimer);
            this.hideTimer = null;
            this.parent.setActiveItem(this.$caller[0]);
            clearTimeout(this.parent.showTimer);
        }

        if (this.curSubmenu && this.curSubmenu.isOpen && this.curSubmenu != submenu && !this.curSubmenu.hideTimer)
        {
            this.clearActiveItem();
            const curSubmenu = this.curSubmenu;
            curSubmenu.hideTimer = setTimeout(() => {
                curSubmenu.hide();
                curSubmenu.hideTimer = null;
            }, this.options.hideDelay);
        }

        if (this.options.onhover) this.options.onhover(li, this);

        if (!submenu || (this.curSubmenu == submenu && this.curSubmenu.isOpen))
            return;

        this.showTimer = setTimeout(() => {
            this.curSubmenu = submenu;
            submenu.showSub();
        }, this.options.showDelay);
    }

    onclick(item, fromMenu)
    {
        if ($(item).is('.mtt-item-disabled,.mtt-menu-indicator,.mtt-item-hidden')) return;
        let r = undefined;
        if (this.options.onclick) r = this.options.onclick(item, fromMenu);
        if (this.root) this.root.close();
        else this.close();
        return r;
    }

    hide()
    {
        for (let i in this.submenu) this.submenu[i].hide();
        clearTimeout(this.showTimer);
        this.$container.hide();
        this.clearActiveItem();
        this.isOpen = false;
    }

    close(event)
    {
        if (!this.isOpen) return;
        if (event)
        {
            // ignore if event (click) was on caller or container
            let t = event.target;
            if (t === this.caller || (t.mttmenu && t.mttmenu === this.ts)) return;
            while (t.parentNode) {
                if (t.parentNode === this.caller || (t.mttmenu && t.mttmenu === this.ts)) return;
                t = t.parentNode;
            }
        }
        this.hide();
        $(this.caller).removeClass('mtt-menu-button-active');
        $(document).off('mousedown.mttmenu');
        $(document).off('keydown.mttmenu');

        // onClose trigger
        if(this.options.onClose && this.options.onClose.call) {
            this.options.onClose.call(this);
        }
    }

    show(caller)
    {
        if (this.isOpen)
        {
            this.close();
            if (this.caller && this.caller === caller) return;
        }
        $(document).triggerHandler('mousedown.mttmenu'); //close any other open menu
        $(document).on('keydown.mttmenu', (event) => {
            if (event.keyCode == 27) {
                this.close(); //close the menu on Esc pressed
            }
        });
        this.caller = caller;
        const $caller = $(caller);

        // beforeShow trigger
        if(this.options.beforeShow && this.options.beforeShow.call) {
            this.options.beforeShow.call(this);
        }

        // adjust width
        if (this.options.adjustWidth) {
            this.$container.width('');
            this.$container.removeClass('mtt-left-adjusted mtt-right-adjusted');
            if ( this.$container.outerWidth(true) > $(window).width() ) {
                this.$container.addClass('mtt-left-adjusted mtt-right-adjusted');
                this.$container.width( $(window).width() - (this.$container.outerWidth(true) - this.$container.width()) );
            }
        }

        //round the width to avoid overflow issues
        this.$container.width( Math.ceil(this.$container.width()) );

        $caller.addClass('mtt-menu-button-active');
        const offset = $caller.offset();
        const containerWidth = this.$container.outerWidth(true);
        const alignRight = this.options.isRTL ^ this.options.alignRight; //alignRight is not for submenu

        const x2 = $(window).width() + $(document).scrollLeft() - containerWidth - 1; // TODO: rtl?
        let x = alignRight ? offset.left + $caller.outerWidth() - containerWidth : offset.left;

        if (x > x2) {
            x = x2; //move left if container overflows right edge
            this.$container.addClass('mtt-right-adjusted');
        }
        if (x < 0) {
            x = 0; //do not cross left edge
            this.$container.addClass('mtt-left-adjusted');
        }

        let y = offset.top + caller.offsetHeight - 1;
        if (y + this.$container.outerHeight(true) > $(window).height() + $(document).scrollTop()) y = offset.top - this.$container.outerHeight();
        if (y < 0) y = 0;

        this.$container.css({ position: 'absolute', top: y, left: x, width:this.$container.width() /*, 'min-width': $caller.width()*/ }).show();
        $(document).on('mousedown.mttmenu', (e) => this.close(e));
        this.isOpen = true;
    }

    showSub()
    {
        // adjust width
        if (this.options.adjustWidth) {
            this.$container.width('');
            this.$container.removeClass('mtt-left-adjusted mtt-right-adjusted');
            if ( this.$container.outerWidth(true) > $(window).width() ) {
                this.$container.addClass('mtt-left-adjusted mtt-right-adjusted');
                this.$container.width( $(window).width() - (this.$container.outerWidth(true) - this.$container.width()) );
            }
        }

        //round the width to avoid overflow issues
        this.$container.width( Math.ceil(this.$container.width()) );

        if (this.parent) this.parent.setActiveItem(this.$caller[0]);
        const offset = this.$caller.offset();
        const containerWidth = this.$container.outerWidth(true);

        let x = 0;
        if (this.options.isRTL) {
            x = offset.left - containerWidth - 1;
            if (x < 0) {
                x = offset.left + this.$caller.outerWidth();
            }
            if ( x + containerWidth > $(window).width() + $(document).scrollLeft() ) {
                x = $(window).width() + $(document).scrollLeft() - containerWidth; // TODO: rtl?
                this.$container.addClass('mtt-right-adjusted');
            }
        }
        else {
            x = offset.left + this.$caller.outerWidth();
            if ( x + containerWidth > $(window).width() + $(document).scrollLeft() ) { // TODO: rtl?
                x = offset.left - containerWidth - 1;
            }
            if (x < 0) {
                x = 0;
                this.$container.addClass('mtt-left-adjusted');
            }
        }

        // find the first "visible" item in the hidden container
        const $firstItem = this.$container.find('li').filter(function() {
            return $(this).css('display') !== 'none';
        }).first();
        const borderTop = parseFloat(this.$container.css('border-top-width')) || 0;
        const paddingTop = parseFloat(this.$container.css('padding-top')) || 0;
        const marginTop = parseFloat($firstItem.css('margin-top')) || 0;
        let y = offset.top - borderTop - paddingTop - marginTop;
        if (y + this.$container.outerHeight(true) > $(window).height() + $(document).scrollTop())
            y = $(window).height() + $(document).scrollTop()- this.$container.outerHeight(true) - 1;
        if (y < 0) y = 0;

        this.$container.css({
            position: 'absolute',
            top: y, left: x,
            width:this.$container.width() /*, 'min-width': this.$caller.outerWidth()*/
        }).show();
        this.isOpen = true;
    }

    destroy()
    {
        for (let i in this.submenu) {
            this.submenu[i].destroy();
            delete this.submenu[i];
        }
        this.$container.off('.mttmenu');
        this.$container.find('li').each((index, el) => {
            if (el.mttMenuSubmenu) el.mttMenuSubmenu = 0;
        }).unbind(); //'click'
        this.clearActiveItem();
        clearTimeout(this.showTimer);
        clearTimeout(this.hideTimer);
        this.showTimer = null;
        this.hideTimer = null;
        this.curSubmenu = null;
        if (this.isOpen) {
            // destroy() can be called for an opened menu (lists are reloaded),
            // so document handlers bound in show() must be released;
            // only one (root) menu can be open at a time, so it is safe
            this.$container.hide();
            $(document).off('mousedown.mttmenu keydown.mttmenu');
            this.isOpen = false;
        }
    }
}


function taskContextMenu(el, id)
{
    if (!isTaskEditable(taskList[id]))
        return false;
    if(!mtt.menus.cmenu) mtt.menus.cmenu = new mttMenu('taskcontextcontainer', {
        onclick: taskContextClick,
        beforeShow: function() {
            var taskId = this.tag;
            $('#taskrow_'+taskId).addClass('menu-active');
            $('#cmenu_copy_link a').attr('href', mtt.urlForTask(taskId));
            $('#cmenu_prio, #cmenu_move, #cmenu_delete').toggle(flag.canManageList);
            $('#cmenupriocontainer li').removeClass('mtt-item-checked');
            $('#cmenu_prio\\:'+ taskList[taskId].prio).addClass('mtt-item-checked');
        },
        onClose: function() {
            $('#tasklist li').removeClass('menu-active');
        },
        alignRight: true
    });
    mtt.menus.cmenu.tag = id;
    mtt.menus.cmenu.show(el);
};

function taskContextClick(el, menu)
{
    if(!el.id) return;
    var taskId = parseInt(mtt.menus.cmenu.tag);
    var id = el.id, value;
    var a = id.split(':');
    if(a.length == 2) {
        id = a[0];
        value = a[1];
    }
    switch(id) {
        case 'cmenu_edit': editTask(taskId); break;
        /*case 'cmenu_note': toggleTaskNote(taskId); break;*/
        case 'cmenu_copy_link': copyTaskLink(taskId); break;
        case 'cmenu_delete': deleteTask(taskId); break;
        case 'cmenu_prio': setTaskPrio(taskId, parseInt(value)); break;
        case 'cmenu_list':
            if(menu.$caller && menu.$caller.attr('id')=='cmenu_move') moveTaskToList(taskId, value);
            break;
    }
};

function copyTaskLink(id)
{
    copyToClipboard(mtt.urlForTask(id)).then(function() {
        flashInfo(mtt.lang.get('linkCopied'));
    }, function() {
        flashError(mtt.lang.get('error'));
    });
};

function copyToClipboard(text)
{
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    // Fallback for non-secure contexts (plain http) where Clipboard API is unavailable
    return new Promise(function(resolve, reject) {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.top = '-1000px';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        let ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        document.body.removeChild(textarea);
        ok ? resolve() : reject(new Error('copy failed'));
    });
};


function moveTaskToList(taskId, listId)
{
    if (curList.id == listId) {
        return;
    }
    mtt.db.request('moveTask', { id:taskId, from:curList.id, to:listId }, function(json) {
        if (!json.total) {
            return;
        }
        const item = json.list[0];
        if (curList.id == -1) {
            taskList[item.id] = item;
        }
        else {
            $('#taskrow_'+taskId).fadeOut('fast', function(){ $(this).remove() });
            delete taskList[taskId];
        }
        loadTasks({ isPagination:1, afterShow: () => {
            if (mtt.pages.curPageId() !== 'tasks') return;
            if (taskList[item.id])
                $('#taskrow_'+item.id).effect("highlight", {color:mtt.theme.editTaskFlashColor}, 'normal');
        }});
    });
    flag.tagsChanged = true;
};


function renderListsSubmenu(selector, idPrefix, disabledListId)
{
    let opened = '';
    let hidden = '';
    tabLists.getAll().forEach( (list) => {
        const classDisabled = (disabledListId !== null && list.id == disabledListId) ? 'mtt-disabled' : '';
        const classHidden = list.hidden ? 'mtt-list-hidden' : '';
        const s = `<li id="${idPrefix}:${list.id}" class="${classHidden} ${classDisabled}">${list.name}</li>`;
        if (list.hidden)
            hidden += s;
        else
            opened += s;
    });
    if (hidden != '')
        opened += '<li class="mtt-menu-delimiter"></li>';
    $(selector + ' ul').html(opened + hidden);
}

function cmenuOnListsLoaded()
{
    if (mtt.menus.cmenu)
        mtt.menus.cmenu.destroy();
    mtt.menus.cmenu = null;
    if (mtt.menus.seltasksaction)
        mtt.menus.seltasksaction.destroy();
    mtt.menus.seltasksaction = null;
    renderListsSubmenu('#cmenulistscontainer', 'cmenu_list', curList.id);
    renderListsSubmenu('#copymenulistscontainer', 'cmenu_copylist', null);
};

function cmenuOnListAdded(list)
{
    cmenuOnListsLoaded();
};

function cmenuOnListRenamed(list)
{
    $('#cmenu_list\\:'+list.id).html(list.name);
    $('#cmenu_copylist\\:'+list.id).html(list.name);
};

function cmenuOnListSelected(a)
{
    const list = a.list;
    $('#cmenulistscontainer li').removeClass('mtt-item-disabled');
    $('#cmenu_list\\:'+list.id).addClass('mtt-item-disabled').removeClass('mtt-list-hidden');
};

function cmenuOnListOrderChanged()
{
    cmenuOnListsLoaded();
};

function cmenuOnListHidden(list)
{
    if (list.id == -1) return;
    cmenuOnListsLoaded();
};


function tabmenuOnListSelected(a)
{
    const list = a.list;
    updatePublishMenuState(list.published);
    if (list.showCompl) {
        $('#btnShowCompleted').addClass('mtt-item-checked');
    }
    else {
        $('#btnShowCompleted').removeClass('mtt-item-checked');
    }
    if (list.feedKey !== undefined && list.feedKey !== '') {
        $('#btnFeedKey').addClass('mtt-item-checked');
        $('#btnShowFeedKey').removeClass('mtt-item-disabled');
    }
    else {
        $('#btnFeedKey').removeClass('mtt-item-checked');
        $('#btnShowFeedKey').addClass('mtt-item-disabled');
    }
};


function listOrderChanged(event, ui)
{
    if (!flag.canManageList)
        return;
    const order = tabLists.updateOrder();
    mtt.db.request('changeListOrder', {order:order});
    mtt.doAction('listOrderChanged', {order:order});
};

function showCompletedToggle()
{
    const act = curList.showCompl ? 0 : 1;
    curList.showCompl = tabLists.get(curList.id).showCompl = act;
    if (act)
        $('#btnShowCompleted').addClass('mtt-item-checked');
    else
        $('#btnShowCompleted').removeClass('mtt-item-checked');
    loadTasks({saveCompl:1});
};

function clearCompleted()
{
    if (!curList) return false;
    mttConfirm( mtt.lang.get('clearCompleted'), function()
    {
        mtt.db.request('clearCompletedInList', {list:curList.id}, function(json){
            if(!parseInt(json.total)) return;
            flag.tagsChanged = true;
            if(curList.showCompl) loadTasks();
        });
    });
};

function showhide(a,b)
{
    a.show();
    b.hide();
};

function findParentNode(el, node)
{
    // in html nodename is in uppercase, in xhtml nodename in in lowercase
    if (el.nodeName.toUpperCase() == node) return el;
    while (el.parentNode) {
        el = el.parentNode;
        if (el.nodeName.toUpperCase() == node) return el;
    }
    return null;
};

function getLiTaskId(el)
{
    var li = findParentNode(el, 'LI');
    if(!li || !li.id) return 0;
    return li.id.split('_',2)[1];
};

function isParentId(el, id)
{
    if(el.id && $.inArray(el.id, id) != -1) return true;
    if(!el.parentNode) return null;
    return isParentId(el.parentNode, id);
};

function dehtml(str)
{
    return str.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
};

function escapeHtml(str) {
    const map = {
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#039;'
    };
    return str.replace(/[&<>"']/g, (m) => map[m]);
}


function slmenuOnListsLoaded()
{
    if (mtt.menus.selectlist) {
        mtt.menus.selectlist.destroy();
        mtt.menus.selectlist = null;
    }

    let opened = '';
    let hidden = '';
    tabLists.getAll().forEach( (list) => {
        const classChecked = (list.id == curList.id) ? 'mtt-item-checked' : '';
        const classHidden = list.hidden ? 'mtt-list-hidden' : '';
        const s = `<li id="slmenu_list:${list.id}" class="list-id-${list.id} ${classChecked} ${classHidden}">
            <div class="menu-icon"></div><a href="${mtt.urlForList(list)}">${list.name}</a><div class="counter hidden"></div></li>`;
        if (list.hidden)
            hidden += s;
        else
            opened += s;
    })
    if (hidden != '')
        opened += '<li class="mtt-menu-delimiter slmenu-hidden-begin mtt-need-list"></li>';
    $('#slmenucontainer ul>.slmenu-lists-begin').nextAll().remove();
    $('#slmenucontainer ul>.slmenu-lists-begin').after(opened + hidden);
};

function slmenuOnListRenamed(list)
{
    $('#slmenucontainer li.list-id-'+list.id).find('a').html(list.name);
};

function slmenuOnListAdded(list)
{
    slmenuOnListsLoaded();
};

function slmenuOnListSelected(a)
{
    const list = a.list;
    $('#slmenucontainer li').removeClass('mtt-item-checked');
    $('#slmenucontainer li.list-id-'+list.id).addClass('mtt-item-checked').removeClass('mtt-list-hidden');

};

function slmenuOnListHidden(list)
{
    if (list.id == -1) return;
    slmenuOnListsLoaded();
};

function slmenuSelect(el, menu)
{
    if(!el.id) return;
    var id = el.id, value;
    var a = id.split(':');
    if(a.length == 2) {
        id = a[0];
        value = a[1];
    }
    if(id == 'slmenu_list') {
        tabSelect(parseInt(value));
    }
    return false;
};

function hideList(listId)
{
    if (typeof listId === 'string') {
        listId = parseInt(listId);
    }
    else if (typeof listId !== 'number') {
        return;
    }

    if (!tabLists.get(listId))
        return false;

    // if we hide current tab find a list to switch
    let listIdToSelect = 0;
    if (curList.id == listId) {
        for (const list of tabLists.getAll()) {
            if (list.id != curList.id && !list.hidden) {
                listIdToSelect = list.id;
                break;
            }
        }
        // do not hide the tab if others are hidden
        if (!listIdToSelect)
            return false;
    }
    tabLists.get(listId).hidden = true;
    let lastVisible = tabLists.lastVisibleId();

    if (listId == -1) {
        $('#list_all').addClass('mtt-tab-hidden').removeClass('mtt-tab-selected');
    }
    else {
        $('#list_'+listId).addClass('mtt-tab-hidden').removeClass('mtt-tab-selected')
            .detach().insertAfter('#list_'+lastVisible);
    }

    const order = tabLists.updateOrder();
    if (!flag.readOnly) {
        mtt.db.request('setHideList', { list: listId, hide: 1, order: order });
    }
    mtt.doAction('listHidden', tabLists.get(listId));

    if (listIdToSelect) {
        tabSelect(listIdToSelect);
    }
}

function getLocalStorageItem(key)
{
    try {
        return localStorage.getItem(key);
    }
    catch (e) {
        console.log(e);
    }
    return null;
}

function setLocalStorageItem(key, value)
{
    try {
        localStorage.setItem(key, value);
    }
    catch (e) {
        console.log(e);
    }
}

function newTaskCounterStart()
{
    clearInterval(mtt.timers.newTaskCounter);
    mtt.timers.newTaskCounter = setInterval(newTaskCounter, 60*1000); //every 60 sec
}

function newTaskCounter()
{
    const params = {
        list: curList.id,
        later: curList.lastTime,
        showCompl: curList.showCompl,
        lists: [],
    };
    tabLists.getAll().forEach( (list) => {
        if (list.hidden || list.id == -1 || list.id == curList.id) {
            return;
        }
        params.lists.push({
            listId: list.id,
            later: list.lastTime
        });
    });

    mtt.db.request("newTaskCounter", params, json => {
        if (json && json.ok) {
            let counters = {};
            let curCounter = 0;
            if (Array.isArray(json.tasks)) {
                json.tasks.forEach((id) => {
                    if (!taskList[id]) {
                        curCounter++;
                    }
                });
            }
            counters[curList.id] = curCounter;

            if (Array.isArray(json.lists)) {
                json.lists.forEach((item) => {
                    counters["" + item.listId] = +item.counter;
                });
            }

            tabLists.getAll().forEach( (list) => {
                if (!list.hidden || list.id != -1) {
                    setNewTaskCounterForList(list.id, counters[list.id]);
                }
            });
            mtt.doAction("newTaskCounterUpdated");
        }
    });
}

function setNewTaskCounterForList(listId, counter)
{
    const list = tabLists.get(listId);
    if (!list) return;
    if (list.newTaskCounterOld) {
        counter += list.newTaskCounterOld;
    }
    if (counter > 0) {
        $('#list_' + listId).find('.counter').text(counter).removeClass('hidden');
        $('#slmenucontainer li.list-id-' + listId).find('.counter').text(counter).removeClass('hidden');
        list.newTaskCounter = counter;
    } else {
        $('#list_' + listId).find('.counter').text('').addClass('hidden');
        $('#slmenucontainer li.list-id-' + listId).find('.counter').text('').addClass('hidden');
        list.newTaskCounter = 0;
    }
}

function newTaskCounterOnListSelected(a)
{
    if (a.prevList && a.prevList.newTaskCounter) {
        a.prevList.newTaskCounterOld = a.prevList.newTaskCounter;
    }
}

/**
 * Set favicon with number of new tasks
 */
function newTaskCounterUpdated()
{
    // Calc a total number of new tasks in visible tabs
    let total = 0;
    tabLists.getAll().forEach( (list) => {
        if (list.newTaskCounter && (!list.hidden || list.id != -1)) {
            total += list.newTaskCounter;
        }
    });

    // Restore original icon
    if (total <= 0) {
        const o = document.querySelectorAll('link[rel="icon"]');
        let oType, oHref;
        for (let i = 0; i < o.length; i++) {
            if (o[i].dataset.ohref) {
                oHref = o[i].dataset.ohref;
                oType = o[i].dataset.otype;
                o[i].parentNode.removeChild(o[i]);
            }
        }
        if (oHref) {
            const n = document.createElement('link');
            n.setAttribute('rel', 'icon');
            n.setAttribute('href', oHref);
            n.setAttribute('type', oType);
            document.querySelector('head').appendChild(n);
        }
        return;
    }

    // Draw new icon
    const c = document.createElement('canvas');
    c.height = c.width = 64;
    const ctx = c.getContext('2d');
    //filled circle in center
    ctx.lineWidth = 4;
    ctx.fillStyle = '#ff0000';
    ctx.beginPath();
    ctx.arc(c.width / 2, c.height / 2, c.width / 2 - 2, 0, 2 * Math.PI, false);
    ctx.fill();
    //number in center
    ctx.font = '48px Helvetica';
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText( total > 9 ? '9+' : total, 32, 32, 50);

    // Save params of original icon
    const o = document.querySelectorAll('link[rel="icon"]');
    let oType, oHref;
    for (let i = 0; i < o.length; i++) {
        oHref = o[i].dataset.ohref;
        oType = o[i].dataset.otype;
        if (!oHref) {
            oHref = o[i].getAttribute('href');
            oType = o[i].getAttribute('type') || '';
        }
        o[i].parentNode.removeChild(o[i]);
    }
    // Set new icon
    const n = document.createElement('link');
    n.setAttribute('rel', 'icon');
    n.setAttribute('href', c.toDataURL()); //"data:image/png;base64,......"
    if (oHref) {
        n.dataset.ohref = oHref;
        n.dataset.otype = oType;
    }
    document.querySelector('head').appendChild(n);
}

/*
    Errors and Info messages
*/

/**
 * Remove a flash notification from the page.
 * @param {HTMLElement} el notification element
 */
function removeFlashMessage(el)
{
    if (el._flashTimer) {
        clearTimeout(el._flashTimer);
        el._flashTimer = 0;
    }
    $(el).fadeOut(200, function() {
        $(el).remove();
    });
}

/**
 * Show a flash notification in the top-right corner of the page.
 * New notifications appear on top, older ones shift down.
 * @param {string} str     short notification text
 * @param {string} details optional details shown in a modal dialog on click
 * @param {string} type    'error' or 'info'
 */
function showFlashMessage(str, details, type)
{
    if (details === undefined) details = '';
    str = dehtml(str);
    details = dehtml(details);

    $("#loading").hide();

    let container = document.getElementById('mtt-flash-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'mtt-flash-container';
        document.body.appendChild(container);
    }

    const el = document.createElement('div');
    el.className = 'mtt-flash ' + (type === 'error' ? 'mtt-error' : 'mtt-info');

    const timeout = type === 'error' ? mtt.options.flashErrorTimeout : mtt.options.flashInfoTimeout;
    el.style.setProperty('--mtt-flash-duration', timeout + 'ms');

    const text = document.createElement('span');
    text.className = 'mtt-flash-text';
    text.textContent = str;

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'mtt-flash-close';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.addEventListener('click', function(event) {
        event.stopPropagation();
        removeFlashMessage(el);
    });

    el.appendChild(text);
    el.appendChild(closeBtn);

    el.addEventListener('click', function() {
        const dialog = mttModalDialog('alert').ok();
        if (str) {
            dialog.header(str);
        }
        dialog.message(details).show();
    });

    // new notification appears on top, older ones shift down
    container.insertBefore(el, container.firstChild);

    // remove the oldest notification if the limit is exceeded
    while (container.children.length > mtt.options.flashMaxVisible) {
        const oldest = container.lastChild;
        if (oldest._flashTimer) {
            clearTimeout(oldest._flashTimer);
        }
        container.removeChild(oldest);
    }

    // auto-dismiss
    el._flashTimer = setTimeout(function() {
        removeFlashMessage(el);
    }, timeout);
}

function flashError(str, details)
{
    showFlashMessage(str, details, 'error');
}

function flashInfo(str, details)
{
    showFlashMessage(str, details, 'info');
}

function removeAllFlashMessages()
{
    // remove all active flash notifications
    const container = document.getElementById('mtt-flash-container');
    if (container) {
        $(container).children('.mtt-flash').each(function() {
            removeFlashMessage(this);
        });
    }
    $("#loading").hide();
}


/*
    Authorization
*/
function updateAccessStatus()
{
    // flag.needAuth is not changed after pageload
    if (!flag.needAuth) {
        $('#mtt').addClass('no-need-auth');
    }

    flag.foreignUser = (mtt.options.username != '' && mtt.options.username != mtt.options.me);

    if (flag.needAuth && (!flag.isLogged || flag.foreignUser)) {
        applyListAccessUI('read');
        if (mtt.options.username != '')
            $("#bar_public").show();
        liveSearchToggle(1);
        $('#slmenucontainer li.list-id--1').addClass('mtt-item-disabled');
    }
    else {
        applyListAccessUI(flag.foreignUser ? 'read' : 'owner');
        $("#bar_public").hide();
        liveSearchToggle(0);
    }
    $('#page_ajax').hide();
}


function logout()
{
    mtt.db.request( 'logout', {}, function(json) {
        flag.isLogged = false;
        if (window.location == mtt.homeUrl) {
            window.location.reload();
        }
        else {
            window.location.assign(mtt.homeUrl);
        }
    });
    return false;
}


/*
    Settings
*/

function showSettings(json = 0)
{
    window.location.assign(mtt.urlForSettings(json));
}

function saveSettings(frm)
{
    if (!frm) {
        return false;
    }
    const params = { save:'ajax' };
    if (frm.dataset.ext) {
        params['ext'] = frm.dataset.ext;
    }
    if (frm.dataset.formId) {
        params['_formId'] = frm.dataset.formId;
    }
    $(frm).find('input:not([type=submit],[type=reset],[type=button],[type=image],[type=file],[type=checkbox],[type=radio]),input:checked,select,textarea').filter(":enabled").each(function() {
        params[this.name || '__'] = this.value;
    });
    // Browsers do not send unchecked checkboxes, so send 0 explicitly.
    // This lets the server distinguish "unchecked in this form" from "field absent from this form".
    $(frm).find('input[type=checkbox]').filter(':enabled').each(function() {
        if (this.name && !(this.name in params)) {
            params[this.name] = '0';
        }
    });
    $(frm).find(":submit").attr('disabled','disabled').blur();
    $.post(frm.action, params, function(json){
        $(frm).find(":submit").removeAttr('disabled');
        if (json.error) {
            mttErrorAlert(json.error);
        }
        else if (json.ok) {
            const msg = json.msg ? json.msg : "OK";
            let cb = undefined;
            if (frm.dataset.okReload) {
                cb = function(){ window.location.reload(); }
            }
            else if (frm.dataset.okRedirect) {
                cb = function(){ window.location.assign(frm.dataset.okRedirect); }
            }
            if (json.isHtmlMsg) {
                mttHtmlAlert(msg, cb);
            }
            else {
                mttAlert(msg, cb);
            }
        }
        else if (json.msg) {
            mttAlert(json.msg);
        }
        else {
            mttAlert("Not OK");
        }
    }, 'json');
}

function activateExtension(activate, ext)
{
    const params = {
        'activate': activate ? 1 : 0,
        'ext': ext
    }
    $.post(mtt.routerPrefix+'controlpanel/extensions', params, function(json){
        window.location.reload();
    }, 'json');
}

function showExtensionSettings(ext, callback, reload)
{
    $('#settings_content').load(mtt.apiUrl + 'ext-settings/' + ext, null, function() {
        if (callback) callback();
        if (!reload) {
            mtt.pageSet('ajax','settings');
            const newTitle = `${ext} - ${mtt.lang.get('set_header')} - ${mtt.options.title}`;
            replaceHistoryState('extSettings', { extSettings:true, ext:ext }, mtt.urlForExtSettings(ext), newTitle );
        }
    });
}

/* old */
function saveExtensionSettings(frm)
{
    if (!frm)
        return false;
    const ext = frm.dataset.ext;
    const params = {};
    $(frm).find("input:hidden,input:text,input:password,input:checked,select,textarea").filter(":enabled").each(function() {
        params[this.name || '__'] = this.value;
    });
    mtt.db.saveExtensionSettings(ext, params, function(json){
        if (json.saved) {
            if (json.msg) showExtensionSettings(ext, function(){ flashInfo(json.msg); }, true);
            else showExtensionSettings(ext, null, true);
        }
        else if (json.msg) {
            flashError(json.msg);
        }
    })
}

function extensionSettingsAction(actionString, ext, formData)
{
    if (actionString === undefined || ext === undefined) return false;
    const a = actionString.split(':', 2);
    if (a.length !== 2) return false;
    const method = a[0],
          action = a[1];
    const success = function(json) {
        if (json.total && json.total > 0) {
            if (json.redirect) {
                window.location.assign(json.redirect);
                return;
            }
            if (json.html) {
                $('#settings_content .mtt-settings-table').html(json.html); //FIXME: maybe whole page?
                return;
            }
            if (json.alertText) {
                mttAlert(json.alertText);
                return;
            }
            const callback = function() {
                if (json.alertTextOnLoad) {
                    mttAlert(json.alertTextOnLoad);
                }
                else if (json.msg) {
                    flashInfo(json.msg, json.details);
                }
                if (json.reload) {
                    setTimeout( function(){
                        //window.location.hash = '';
                        window.location.reload();
                    }, 1000);
                }
            }
            showExtensionSettings(ext, callback, true);
        }
        else if (json.msg) {
            flashInfo(json.msg, json.details);
        }
    };
    mtt.db.actionExtensionSettings(ext, action, method, formData, success);
}
mtt.extensionSettingsAction = extensionSettingsAction;

function cpAction(el, action, formData)
{
    const success = function(json) {
        if (json.error || !json.ok) {
            mttErrorAlert(json.error ? json.error : "Error");
        }
        else if (json.ok)
        {
            if (json.redirect && !json.msg) {
                window.location.assign(json.redirect);
                return;
            }
            if (json.reload && !json.msg) {
                window.location.reload();
                return;
            }
            const alertFunction = json.html ? mttHtmlAlert : mttAlert;
            const msg = json.html ? json.html : json.msg ? json.msg : "OK";
            let cb = undefined;
            if (json.redirect)    cb = () => window.location.assign(json.redirect);
            else if (json.reload) cb = () => window.location.reload();
            alertFunction(msg, cb);

        }
    };
    mtt.db.controlPanelAction(action, formData, success);
}
mtt.cpAction = cpAction;


/*
 *  Dialogs
 */

function mttConfirm(msg, callbackOk, callbackCancel)
{
    mttModalDialog('confirm').message(msg).ok(callbackOk).cancel(callbackCancel).show();
}

function mttPrompt(msg, defaultValue, callbackOk, callbackCancel)
{
    mttModalDialog('prompt').message(msg).default(defaultValue).ok(callbackOk).cancel(callbackCancel).show();
}

function mttAlert(msg, callbackOk)
{
    mttModalDialog().ok(callbackOk).message(msg).show();
}

function mttHtmlAlert(msg, callbackOk)
{
    mttModalDialog().ok(callbackOk).htmlMessage(msg).show();
}

function mttErrorAlert(msg, callbackOk)
{
    mttModalDialog().ok(callbackOk).header("Error").message(msg).show();
}

function mttModalDialog(dialogType = 'alert')
{
    if ( ! (this instanceof mttModalDialog) ) return new mttModalDialog(dialogType);
    let dialog = this;
    this.type = dialogType;
    this.showHeader = false;
    let lastScrollTop = 0;

    this.close = function() {
        //restore scrolling
        $('body').css({
            'position': '',
            'top': ''
        });
        window.scrollTo(window.pageXOffset,  lastScrollTop);
        $("html").removeClass('mtt-modal-dialog-active');
        $("#modal_overlay, #modal").hide();
        $("#btnModalOk").off('click');
        $("#btnModalCancel").off('click');
        $("#modalMessage").text('');
        $("#modalTextInput").val('').off('keyup.mttmodal');
        $(document).off('keydown.mttmodal');
    } ;

    this.ok = function(callback) {
        $("#btnModalOk").on('click', function() {
            const value = $("#modalTextInput").val();
            dialog.close();
            if (typeof callback === 'function')
                callback( dialog.type === 'prompt' ? value : null );
        });
        return dialog;
    };

    this.cancel = function(callback) {
        $("#btnModalCancel").on('click', function() {
            dialog.close();
            if (typeof callback === 'function')
                callback();
        });
        return dialog;
    };

    this.message = function(msg = '') {
        $("#modalMessage").text(msg);
        return dialog;
    };

    this.htmlMessage = function(msg = '') {
        $("#modalMessage").html(msg);
        return dialog;
    };

    this.header = function(msg = '') {
        if (msg != '') {
            dialog.showHeader = true;
        }
        $("#modalHeader").text(msg);
        return dialog;
    };

    this.default = function(value = '') {
        $("#modalTextInput").val(value);
        return dialog;
    }

    this.show = function() {
        let modalOverlay = document.getElementById("modal_overlay");
        if (!modalOverlay) {
            modalOverlay = document.createElement("div");
            modalOverlay.id = "modal_overlay";
            modalOverlay.style.cssText = "position: fixed; z-index: 999; left: 0; top: 0; width: 100%; height: 100%; background-color: black; opacity: 0.6; display:none;";
            document.getElementsByTagName('body')[0].appendChild(modalOverlay);
        }

        document.getElementById('modal').dataset.dialog = dialog.type;
        dialog.showHeader ? $("#modalHeader").show() : $("#modalHeader").hide();

        if (dialog.type === 'confirm') {
            $("#btnModalCancel").show();
            $("#modalTextInput").hide();
        }
        else if(dialog.type === 'prompt') {
            $("#btnModalCancel").show();
            $("#modalTextInput").show();
            $("#modalTextInput").on("keyup.mttmodal", function(e) {
                if (e.keyCode == 13) {
                    $("#btnModalOk").click();
                }
            });
        }
        else {
            $("#btnModalCancel").hide();
            $("#modalTextInput").hide();
        }

        $(document).on('keydown.mttmodal', function(event) {
            if (event.keyCode == 27) {
                dialog.close();
            }
        });

        //disable background scrolling
        lastScrollTop = window.pageYOffset;
        $('body').css({
            'position': 'fixed',
            'top': `-${lastScrollTop}px`
        })

        $("html").addClass('mtt-modal-dialog-active');
        $("#modal_overlay, #modal").show();
        $("#modalTextInput").focus();
        return dialog;
    };
}

/*
 *  History and Hash change
 */


/**
 * Manipulate browser history manually.
 * //TODO: use window.location and hashchange event ?
 * @param {object} state History Api state data
 * @param {string} url   document url. appended to the state.
 * @param {string} title document title to set. appended to the state.
 */
function updateHistoryState(state, url, title)
{
    if (!mtt.options.history) {
        document.title = title;
        return;
    }
    if (flag.dontChangeHistoryOnce) {
        flag.dontChangeHistoryOnce = false;
    }
    else {
        if (mtt.lastHistoryState) {
            //mtt.lastHistoryState.title = document.title;
            window.history.pushState(mtt.lastHistoryState, mtt.lastHistoryState.title, mtt.lastHistoryState.url);
        }
        state.url = url;
        state.title = title;
        window.history.replaceState(state, title, url); //also refresh visible URL
    }
    mtt.lastHistoryState = history.state;
    flag.firstLoad = false;
    document.title = title;
}

function replaceHistoryState(param, _state, url, title)
{
    if (!mtt.options.history) {
        document.title = title;
        return;
    }
    if (flag.dontChangeHistoryOnce) {
        flag.dontChangeHistoryOnce = false;
    }
    const state = history.state;
    if (state && state[param]) {
        _state.url = url;
        _state.title = title;
        history.replaceState(_state, '', url);
        document.title = title;
        mtt.lastHistoryState = history.state;
    }
    else {
        updateHistoryState(_state, url, title);
    }
}

function replaceHistoryUrl(url)
{
    if (!mtt.options.history) {
        document.title = title;
        return;
    }
    const state = history.state;
    window.history.replaceState(state, '', url);
}

function historyOnPopState(event)
{
    if (!event.state) return;
    if (event.state.list && mtt.pages.current &&
        ((mtt.pages.current.page == 'ajax' && mtt.pages.current.pageClass == 'settings') || mtt.pages.current.page == 'taskviewer') ) {
        // Here we go back to tasklist from settings or view task, no reload.
        // Just show and hide pages without history actions.
        mtt.pageBack();
        flag.dontChangeHistoryOnce = true;
        updateHistoryState( { list:event.state.list }, event.state.url, event.state.title );
    }
    else if (event.state.task) {
        flag.dontChangeHistoryOnce = true;
        viewTask(event.state.task);
    }
    else if (event.state.list) {
        flag.dontChangeHistoryOnce = true;
        tabSelect(event.state.list);
    }
    else if (event.state.settings) {
        mtt.pageBack(); // will do nothing if back from tasks
        flag.dontChangeHistoryOnce = true;
        mtt.lastHistoryState = event.state;
        // will pageSet() if back from tasks
        // will not pageSet() if back from extSettings
        showSettings(event.state.settingsJson);
    }
    else if (event.state.extSettings) {
        flag.dontChangeHistoryOnce = true;
        showExtensionSettings(event.state.ext);
    }
    else {
        console.log("unexpected: nothing to pop");
    }
}


})();
