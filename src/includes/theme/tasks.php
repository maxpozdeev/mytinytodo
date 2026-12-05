
<script type="text/javascript">
$().ready(function(){
  mytinytodo.run();
});
</script>



<!-- Page: Tasks -->
<div id="page_tasks" style="display:none">

<div id="lists">
  <div class="tabs-n-button">
    <ul class="mtt-tabs"></ul>
    <div class="mtt-tabs-new-button" title="<?php _e('list_new'); ?>"><div class="tab-height-wrapper"><span></span></div></div>
  </div>
  <div id="tabs_buttons">
    <div class="tab-height-wrapper">
      <div class="mtt-tabs-select-button mtt-img-button" title="<?php _e('list_select'); ?>"><span></span></div>
    </div>
  </div>
</div>


<div id="toolbar">

<div class="newtask-n-search-container mtt-invis-on-select-tasks">
<div class="taskbox-c">
  <div class="mtt-taskbox">
   <form id="newtask_form" method="post">
     <input type="text" name="task" value="" maxlength="250" id="task" autocomplete="off" placeholder="<?php _e('htab_newtask');?>">
     <div id="newtask_submit" class="mtt-taskbox-icon" title="<?php _e('btn_add');?>"></div>
   </form>
  </div>
  <a href="#" id="newtask_adv" class="mtt-img-button" title="<?php _e('advanced_add');?>"><span></span></a>
</div>
<div class="searchbox-c">
  <div class="mtt-searchbox">
    <input type="text" name="search" value="" maxlength="250" id="search" autocomplete="off" placeholder="<?php _e('htab_search');?>">
    <div id="search_options" class="mtt-searchbox-icon mtt-icon-search"></div>
    <div id="search_close" class="mtt-searchbox-icon mtt-icon-cancelsearch"></div>
  </div>
</div>
</div>

<div id="searchbar" style="display:none"><?php _e('searching');?> <span id="searchbarkeyword"></span></div>

<div id="mtt-tag-toolbar" style="display:none">
  <div class="tag-toolbar-content">
  <span id="mtt-tag-filters"></span>
  </div>
  <div class="tag-toolbar-close"><div id="mtt-tag-toolbar-close" class="mtt-img-button"><span></span></div></div>
</div>

</div>



<h1 class="page-title">
  <span id="taskview" class="mtt-menu-button mtt-hide-on-select-tasks"><span class="btnstr"><?php _e('tasks');?></span> <span id="total"></span> <span class="arrdown"></span></span>
  <span class="mtt-notes-showhide mtt-hide-on-select-tasks"><?php _e('notes');?> <a href="#" id="mtt-notes-show"><?php _e('notes_show');?></a> / <a href="#" id="mtt-notes-hide"><?php _e('notes_hide');?></a></span>
  <label id="seltask_all_label" class="mtt-show-on-select-tasks"><input type="checkbox" id="seltask_all"></label>
  <span id="total_selected" class="mtt-show-on-select-tasks"></span>
  <span class="page-title-right">
    <span id="sortmenubtn" class="mtt-menu-button mtt-hide-on-select-tasks"><span class="title"><?php _e('sortShort');?></span> <span class="arrdown2"></span></span>
    <span id="tagcloudbtn" class="mtt-menu-button mtt-hide-on-select-tasks"><span class="title"><?php _e('tagcloud');?></span> <span class="arrdown2"></span></span>
    <span id="seltasksactionbtn" class="mtt-menu-button mtt-show-on-select-tasks-some"><span class="title"><?php _e('Action');?></span> <span class="arrdown2"></span></span>
    <span id="seltaskstagsbtn" class="mtt-menu-button mtt-show-on-select-tasks-some"><span class="title"><?php _e('tags');?></span> <span class="arrdown2"></span></span>
    <span id="seltasksbtn" class="mtt-img-button"><span></span>&nbsp;</span>
</span>
</h1>

<div id="tasks_info" style="display:none;">
  <div class="v"></div>
</div>

<ol id="tasklist" class="sortable"></ol>

<div id="pagination">
  <ul></ul>
  <select></select>
</div>

</div>
<!-- End of page_tasks -->


<!-- Page: Edit Task -->
<div id="page_taskedit" style="display:none">

<h1 class="page-title mtt-inadd"><a class="mtt-back-button"></a><?php _e('add_task');?></h1>
<h1 class="page-title mtt-inedit"><a class="mtt-back-button"></a><?php _e('edit_task');?> <a id="taskedit_id" href=""></a></h1>

<div id="taskedit_info" class="mtt-inedit">
    <div class="date-created"><?php _e('taskdate_created'); ?>: <span class="date-created-value"></span></div>
    <div class="date-completed"><?php _e('taskdate_completed'); ?>: <span class="date-completed-value"></span></div>
    <div class="date-edited"><?php _e('taskdate_edited'); ?>: <span class="date-edited-value"></span></div>
</div>

<form id="taskedit_form" name="edittask" method="post">
<input type="hidden" name="isadd" value="0">
<input type="hidden" name="id" value="">

<div class="form-container">
<div class="form-row form-row-short" id="taskedit_prio_row">
  <span class="h"><?php _e('priority');?></span>
  <select name="prio" class="form-input">
    <option value="2">+2</option>
    <option value="1">+1</option>
    <option value="0" selected="selected">&plusmn;0</option>
    <option value="-1">&minus;1</option>
  </select>
</div>
<div class="form-row form-row-short" id="taskedit_duedate_row">
  <span class="h"><?php _e('due');?> </span>
  <input name="duedate" id="duedate" value="" class="in100 form-input" title="Y-M-D, M/D/Y, D.M.Y, M/D, D.M" autocomplete="off" type="text">
</div>
<div class="form-row">
  <div class="h"><?php _e('task');?></div>
  <input type="text" name="task" value="" class="inmax form-input" maxlength="250" autocomplete="off">
</div>
<div class="form-row form-row-header-actions">
  <div class="h">
    <?php _e('note');?>
    <span id="taskedit_note_edit_btn" class="note-toggle-action" style="display:none"><?php _e('action_edit');?></span>
    <span id="taskedit_note_preview_btn" class="note-toggle-action"><?php _e('action_preview');?></span>
  </div>
  <textarea id="taskedit_note_editor" name="note" class="inmax form-input" spellcheck="false"></textarea>
  <div id="taskedit_note_preview" class="task-note markdown-note" style="display:none;"></div>
</div>
<div class="form-row" id="taskedit_tags_row">
  <div class="h"><?php _e('tags');?></div>
  <table cellspacing="0" cellpadding="0" width="100%"><tr>
    <td><input type="text" name="tags" id="edittags" value="" class="inmax form-input" maxlength="750" autocomplete="off"></td>
    <td class="alltags-cell">
      <a href="#" id="alltags_show"><?php _e('alltags_show');?></a>
      <a href="#" id="alltags_hide" style="display:none"><?php _e('alltags_hide');?></a>
    </td></tr>
  </table>
</div>
<div class="form-row" id="alltags" style="display:none;"></div>
<div class="form-row form-bottom-buttons">
  <button type="submit"><?php _e('save');?></button>
  <button class="mtt-back-button"><?php _e('cancel');?></button>
</div>
</div>
</form>

</div>
<!-- end of page_taskedit -->

<!-- Page: View Task -->
<div id="page_taskviewer" style="display:none">
<h1 class="page-title">
  <a class="mtt-back-button"></a>
  <div><span class="title"></span> <a id="taskviewer_id" href=""></a></div>
</h1>
  <div class="container">
    <div class="left">
      <div class="no-note"><?php _e('no_note'); ?></div>
      <div class="task-note markdown-note"></div>
    </div>
    <div class="right">
      <div class="property prio"><?php _e('priority');?>: <span class="content"></span> </div>
      <div class="property due"><?php _e('due');?>: <span class="content"></span> </div>
      <div class="property tags"><?php _e('tags');?>: <span class="content"></span> </div>
      <div class="property list"><?php _e('list');?>: <span class="content"></span> </div>
      <div class="form-bottom-buttons">
        <button id="taskviewer_edit_btn"><?php _e('edit_task');?></button>
        <button class="mtt-back-button"><?php _e('close');?></button>
      </div>
    </div>
  </div>
</div>
<!-- end of page_taskviewer -->


<div id="page_ajax" style="display:none">
</div>

<div id="taskviewcontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li id="view_tasks"><?php _e('tasks');?></li>
  <li id="view_past"><?php _e('f_past');?></li>
  <li id="view_today"><?php _e('f_today');?></li>
  <li id="view_soon"><?php _e('f_soon');?></li>
</ul>
</div>

<div id="tagcloud" style="display:none">
  <div class="actions">
    <div class="filterbar">
      <input id="tagcloudAllLists" type="checkbox"> <label for="tagcloudAllLists"><?php _e('showTagsFromAllLists');?></label>
      <input type="text" class="form-input" id="tagcloudSearch" autocomplete="off" placeholder="<?php _e('filterTags');?>">
    </div>
    <div id="tagcloudcancel" class="mtt-img-button"><span></span></div>
  </div>
  <div class="content">
    <div id="tagcloudload"></div>
    <div id="tagcloudcontent"></div>
  </div>
</div>


<div id="listmenucontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li class="mtt-need-list mtt-need-real-list" id="btnRenameList"><?php _e('list_rename');?></li>
  <li class="mtt-need-list mtt-need-real-list" id="btnDeleteList"><?php _e('list_delete');?></li>
  <li class="mtt-need-list mtt-need-real-list" id="btnClearCompleted"><?php _e('list_clearcompleted');?></li>
  <li class="mtt-need-list" id="btnHideList"><?php _e('list_hide');?></li>
  <li class="mtt-menu-delimiter"></li>
  <li class="mtt-need-list mtt-need-real-list mtt-menu-indicator" id="btnAccessMode" submenu="listaccessmenucontainer"><div class="submenu-icon"></div><?php _e('list_accessmode');?></li>
  <li class="mtt-need-list mtt-need-real-list mtt-menu-indicator" submenu="listsharemenucontainer"><div class="submenu-icon"></div><?php _e('list_share'); ?></li>
  <li class="mtt-menu-delimiter mtt-need-real-list"></li>
  <li class="mtt-need-list" id="btnShowCompleted"><div class="menu-icon"></div><?php _e('list_showcompleted');?></li>
</ul>
</div>

<div id="listsharemenucontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li class="mtt-need-list mtt-need-real-list" id="btnRssFeed"><div class="menu-icon"></div><a href="#"><?php _e('list_rssfeed');?></a></li>
  <li class="mtt-need-list mtt-need-real-list" id="btnExportCSV"><a href="#"><?php _e('list_export_to_csv');?></a></li>
  <li class="mtt-need-list mtt-need-real-list" id="btnExportICAL"><a href="#"><?php _e('list_export_to_ical');?></a></li>
</ul>
</div>

<div id="listaccessmenucontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li class="mtt-need-list mtt-need-real-list" id="listaccess_0"><div class="menu-icon"></div><?php _e('list_access_private');?></li>
  <li class="mtt-need-list mtt-need-real-list" id="listaccess_1"><div class="menu-icon"></div><?php _e('list_access_read');?></li>
  <li class="mtt-need-list mtt-need-real-list" id="listaccess_2"><div class="menu-icon"></div><?php _e('list_access_create');?></li>
  <li class="mtt-menu-delimiter"></li>
  <li class="mtt-need-list mtt-need-real-list" id="btnFeedKey"><div class="menu-icon"></div><?php _e('list_enable_feedkey');?></li>
  <li class="mtt-need-list mtt-need-real-list" id="btnShowFeedKey"><div class="menu-icon"></div><?php _e('list_show_feedkey');?></li>
</ul>
</div>

<div id="sortmenucontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li class="mtt-need-list mtt-need-real-list sort-item" id="sortByHand"><div class="menu-icon"></div><?php _e('sortByHand');?> <span class="mtt-sort-direction"></span></li>
  <li class="mtt-need-list sort-item" id="sortByDateCreated"><div class="menu-icon"></div><?php _e('sortByDateCreated');?> <span class="mtt-sort-direction"></span></li>
  <li class="mtt-need-list sort-item" id="sortByPrio"><div class="menu-icon"></div><?php _e('sortByPriority');?> <span class="mtt-sort-direction"></span></li>
  <li class="mtt-need-list sort-item" id="sortByDueDate"><div class="menu-icon"></div><?php _e('sortByDueDate');?> <span class="mtt-sort-direction"></span></li>
  <li class="mtt-need-list sort-item" id="sortByDateModified"><div class="menu-icon"></div><?php _e('sortByDateModified');?> <span class="mtt-sort-direction"></span></li>
  <li class="mtt-need-list sort-item" id="sortByTitle"><div class="menu-icon"></div><?php _e('sortByTitle');?> <span class="mtt-sort-direction"></span></li>
</ul>
</div>

<div id="seltasksactioncontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li id="seltasks_complete"><?php _e('action_mark_completed');?></li>
  <li id="seltasks_reopen"><?php _e('action_mark_open');?></li>
  <li id="seltasks_move" class="mtt-menu-indicator" submenu="cmenulistscontainer"><div class="submenu-icon"></div><?php _e('action_move');?></li>
  <li id="seltasks_copy" class="mtt-menu-indicator" submenu="copymenulistscontainer"><div class="submenu-icon"></div><?php _e('action_copy');?></li>
  <li id="seltasks_delete"><?php _e('action_delete');?></li>
</ul>
</div>

<div id="seltaskstagscontainer" class="mtt-menu-container" style="display:none">
  <div class="actions">
    <div class="filterbar">
      <!--<input type="checkbox" id="seltaskstagsAllLists"> <label for="seltaskstagsAllLists"><?php _e('showTagsFromAllLists');?></label>-->
      <input type="text" class="form-input" id="seltaskstagsSearch" autocomplete="off" placeholder="<?php _e('filterTags');?>">
    </div>
  </div>
  <ul id="seltaskstagscontent"></ul>
</div>

<div id="taskcontextcontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li id="cmenu_edit"><b><?php _e('action_edit');?></b></li>
  <li id="cmenu_prio" class="mtt-menu-indicator" submenu="cmenupriocontainer"><div class="submenu-icon"></div><?php _e('action_priority');?></li>
  <li id="cmenu_move" class="mtt-menu-indicator" submenu="cmenulistscontainer"><div class="submenu-icon"></div><?php _e('action_move');?></li>
  <li id="cmenu_copy_link"><a href="#"><?php _e('action_copy_link');?></a></li>
  <li id="cmenu_delete"><?php _e('action_delete');?></li>
</ul>
</div>

<div id="cmenupriocontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li id="cmenu_prio:2"><div class="menu-icon"></div>+2</li>
  <li id="cmenu_prio:1"><div class="menu-icon"></div>+1</li>
  <li id="cmenu_prio:0"><div class="menu-icon"></div>&plusmn;0</li>
  <li id="cmenu_prio:-1"><div class="menu-icon"></div>&minus;1</li>
</ul>
</div>

<div id="cmenulistscontainer" class="mtt-menu-container" style="display:none">
<ul>
</ul>
</div>

<div id="copymenulistscontainer" class="mtt-menu-container" style="display:none">
<ul>
</ul>
</div>

<div id="slmenucontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li id="slmenu_list:-1" class="list-id--1"><div class="menu-icon"></div><a href="#alltasks"><?php _e('alltasks'); ?></a></li>
  <li class="mtt-menu-delimiter slmenu-lists-begin mtt-need-list"></li>
</ul>
</div>

<div id="searchoptionscontainer" class="mtt-menu-container" style="display:none">
<ul>
  <li id="somenu_title" data-opt="title"><div class="menu-icon"></div> <?php _e('task_title');?> </li>
  <li id="somenu_note" data-opt="note"><div class="menu-icon"></div> <?php _e('note');?> </li>
  <li id="somenu_tags" data-opt="tags"><div class="menu-icon"></div> <?php _e('tags');?> </li>
</ul>
</div>
