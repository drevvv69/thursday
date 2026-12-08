(function(){
  const region=document.createElement("div");
  region.className="toast-region";
  document.body.appendChild(region);
  const announcer=document.createElement("div");
  announcer.className="visually-hidden";
  announcer.setAttribute("aria-live","polite");
  announcer.setAttribute("aria-atomic","true");
  document.body.appendChild(announcer);

  const utilityBar=document.querySelector(".role-utility-bar");
  const actionZone=document.querySelector(".role-right-zone");
  let utilityHomeMarker=null;
  if(utilityBar){
    utilityHomeMarker=document.createComment("role utility placement");
    utilityBar.parentNode.insertBefore(utilityHomeMarker,utilityBar);
  }
  const headerActionsViewport=window.matchMedia("(max-width: 1023.98px)");
  const mobileFilterViewport=window.matchMedia("(max-width: 767.98px)");
  const syncMobileFilterToggles=()=>{
    document.querySelectorAll("details.mobile-filter-toggle").forEach(toggle=>{
      toggle.open=!mobileFilterViewport.matches;
    });
  };
  syncMobileFilterToggles();
  if(mobileFilterViewport.addEventListener)mobileFilterViewport.addEventListener("change",syncMobileFilterToggles);
  else mobileFilterViewport.addListener(syncMobileFilterToggles);
  const placeUtilityBar=()=>{
    if(!utilityBar)return;
    if(headerActionsViewport.matches&&actionZone){
      if(utilityBar.parentNode!==actionZone)actionZone.append(utilityBar);
    }else if(utilityHomeMarker?.parentNode&&utilityBar.parentNode!==utilityHomeMarker.parentNode){
      utilityHomeMarker.parentNode.insertBefore(utilityBar,utilityHomeMarker.nextSibling);
    }
  };
  placeUtilityBar();
  if(headerActionsViewport.addEventListener)headerActionsViewport.addEventListener("change",placeUtilityBar);
  else headerActionsViewport.addListener(placeUtilityBar);
  window.addEventListener("resize",placeUtilityBar);

  const utilityTitle=document.querySelector(".role-page-title");
  const mainTitle=document.querySelector("#main-content h1");
  if(utilityTitle&&mainTitle){
    const normalizeTitle=value=>value.replace(/\s+/g," ").trim().toLocaleLowerCase();
    if(normalizeTitle(utilityTitle.textContent)===normalizeTitle(mainTitle.textContent)){
      mainTitle.classList.add("role-page-title-in-utility");
    }
  }

  const menuButton=document.querySelector(".role-menu-toggle");
  const drawer=menuButton&&document.getElementById(menuButton.getAttribute("aria-controls"));
  const topbar=menuButton&&menuButton.closest(".role-topbar");
  if(menuButton&&drawer&&topbar){
    const mobileViewport=window.matchMedia("(max-width: 767.98px)");
    const syncDrawer=()=>topbar.classList.toggle("mobile-drawer-open",mobileViewport.matches&&drawer.classList.contains("open"));
    new MutationObserver(syncDrawer).observe(drawer,{attributes:true,attributeFilter:["class"]});
    syncDrawer();
    window.addEventListener("resize",syncDrawer);
    document.addEventListener("click",event=>{
      if(!mobileViewport.matches||!drawer.classList.contains("open"))return;
      if(drawer.contains(event.target)||menuButton.contains(event.target)||event.target.closest(".role-right-zone"))return;
      drawer.classList.remove("open");
      menuButton.setAttribute("aria-expanded","false");
      menuButton.focus();
    });
  }

  window.UI={
    announce(message){
      announcer.textContent="";
      window.setTimeout(()=>{announcer.textContent=message;},10);
    },
    toast(message,type="success"){
      const item=document.createElement("div");
      item.className="toast "+type;
      item.setAttribute("role",type==="error"?"alert":"status");
      item.textContent=message;
      region.appendChild(item);
      setTimeout(()=>item.remove(),4000);
    },
    makeSortable(table){
      if(!table)return;
      table.querySelectorAll("thead th").forEach((header,index)=>{
        if(header.dataset.sortDisabled==="true")return;
        header.setAttribute("tabindex","0");
        header.setAttribute("role","button");
        header.style.cursor="pointer";
        header.dataset.sortDirection="none";
        const sort=()=>{
          const direction=header.dataset.sortDirection==="asc"?"desc":"asc";
          table.querySelectorAll("thead th").forEach(th=>{th.dataset.sortDirection="none";th.setAttribute("aria-sort","none");th._arrow && th._arrow.remove();});
          header.dataset.sortDirection=direction;
          header.setAttribute("aria-sort",direction==="asc"?"ascending":"descending");
          const arrow=document.createElement("span");arrow.textContent=direction==="asc"?" ▲":" ▼";header._arrow=arrow;header.appendChild(arrow);
          const tbody=table.tBodies[0];
          const rows=[...tbody.querySelectorAll("tr")].filter(row=>row.querySelectorAll("td").length);
          const type=header.dataset.sortType||"text";
          rows.sort((a,b)=>{
            const av=a.cells[index]?.getAttribute("data-sort")??a.cells[index]?.textContent.trim()??"";
            const bv=b.cells[index]?.getAttribute("data-sort")??b.cells[index]?.textContent.trim()??"";
            let cmp;
            if(type==="number")cmp=Number(av||0)-Number(bv||0);
            else if(type==="date")cmp=new Date(av||0)-new Date(bv||0);
            else cmp=av.localeCompare(bv,undefined,{sensitivity:"base",numeric:true});
            return direction==="asc"?cmp:-cmp;
          });
          rows.forEach(row=>tbody.appendChild(row));
          this.announce("Table sorted "+(direction==="asc"?"ascending":"descending")+" by "+header.textContent.replace(/[▲▼]/g,"").trim()+".");
        };
        header.addEventListener("click",sort);
        header.addEventListener("keydown",event=>{if(event.key==="Enter"||event.key===" "){event.preventDefault();sort();}});
      });
    },
    trapFocus(container){
      const focusable=()=>[...container.querySelectorAll('button:not([disabled]),a[href],input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]')].filter(el=>el.offsetParent!==null);
      const previous=document.activeElement;
      const first=focusable()[0];
      if(first)first.focus();
      container.addEventListener("keydown",event=>{
        if(event.key==="Escape"){
          if(typeof container.close==="function")container.close();
          else container.classList.remove("open");
          if(previous&&typeof previous.focus==="function")previous.focus();
        }
        if(event.key==="Tab"){
          const items=focusable();
          if(!items.length)return;
          const first=items[0],last=items[items.length-1];
          if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}
          else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
        }
      });
      if(typeof container.showModal==="function"){
        container.addEventListener("close",()=>previous?.focus());
      }
    }
  };

  document.addEventListener("DOMContentLoaded",()=>{
    document.querySelectorAll("table[data-sortable]").forEach(table=>window.UI.makeSortable(table));
    document.querySelectorAll("tr[data-href]").forEach(row=>{
      row.setAttribute("tabindex","0");
      row.setAttribute("role","link");
      row.addEventListener("click",event=>{
        if(!event.target.closest("a,button,input,select,textarea,[contenteditable='true']"))window.location.assign(row.dataset.href);
      });
      row.addEventListener("keydown",event=>{
        if(event.target!==row&&event.target.closest("a,button,input,select,textarea,[contenteditable='true']"))return;
        if(event.key==="Enter"||event.key===" "){
          event.preventDefault();
          window.location.assign(row.dataset.href);
        }
      });
    });
    document.querySelectorAll("dialog,.modal-back").forEach(panel=>window.UI.trapFocus(panel));
    document.querySelectorAll("input[required],select[required],textarea[required]").forEach(field=>{
      const label=document.querySelector('label[for="'+CSS.escape(field.id)+'"]');
      if(label&&!/\*\s*$/.test(label.textContent)&&field.id)label.append(document.createTextNode(" *"));
    });
  });

  const closeNotifications=()=>{
    document.querySelectorAll(".notification-menu-wrap[open]").forEach(menu=>{menu.open=false;});
  };
  const closeAccountMenus=()=>{
    document.querySelectorAll(".account-menu-wrap[open]").forEach(menu=>{menu.open=false;});
    const button=document.getElementById("citizenAccountBtn");
    const menu=document.getElementById("citizenAccountMenu");
    if(button&&menu){
      menu.hidden=true;
      button.setAttribute("aria-expanded","false");
    }
  };
  const closePopupMenus=(except=null)=>{
    if(!except?.matches(".notification-menu-wrap"))closeNotifications();
    if(!except?.matches(".account-menu-wrap"))closeAccountMenus();
    document.querySelectorAll(".row-actions[open]").forEach(menu=>{
      if(menu!==except)menu.open=false;
    });
  };

  document.addEventListener("toggle",event=>{
    const menu=event.target;
    if(!(menu instanceof HTMLElement)||!menu.open)return;
    if(menu.matches(".notification-menu-wrap, .account-menu-wrap, .row-actions"))closePopupMenus(menu);
  },true);

  const closeHeaderMenus=()=>{
    closeNotifications();
    closeAccountMenus();
  };
  document.addEventListener("keydown",event=>{
    if(event.key==="Escape")closeHeaderMenus();
  });
  window.addEventListener("scroll",event=>{
    const notificationMenu=document.querySelector(".notification-menu-wrap[open]");
    const notificationList=notificationMenu?.querySelector(".notification-list");
    if(!notificationMenu&&!document.querySelector(".account-menu-wrap[open]"))return;
    if(notificationList&&event.target instanceof Node&&notificationList.contains(event.target))return;
    closeHeaderMenus();
  },{passive:true,capture:true});

  document.addEventListener("click",event=>{
    const popup=event.target.closest(".notification-menu-wrap, .account-menu-wrap, .row-actions");
    if(popup)closePopupMenus(popup);
    else if(event.target.closest("#citizenAccountBtn, #citizenAccountMenu"))closePopupMenus();

    const open=event.target.closest("[data-open]");
    if(open){
      const panel=document.getElementById(open.dataset.open);
      if(panel){
        closePopupMenus();
        if(typeof panel.showModal==="function"){panel.showModal();}
        else panel.classList.add("open");
      }
    }
    const close=event.target.closest("[data-close]");
    if(close){
      const panel=close.closest("dialog,.modal-back");
      if(panel&&typeof panel.close==="function")panel.close();
      else if(panel)panel.classList.remove("open");
    }
    const toggle=event.target.closest("[data-password-toggle]");
    if(!toggle)return;
    const input=document.getElementById(toggle.dataset.passwordToggle);
    if(!input)return;
    const show=input.type==="password";
    input.type=show?"text":"password";
    toggle.textContent=show?"Hide":"Show";
    toggle.setAttribute("aria-label",(show?"Hide":"Show")+" password");
    toggle.setAttribute("aria-pressed",show?"true":"false");
  });

  document.querySelectorAll("[data-password-toggle]").forEach(toggle=>{
    if(!toggle.hasAttribute("aria-label"))toggle.setAttribute("aria-label","Show password");
    if(!toggle.hasAttribute("aria-pressed"))toggle.setAttribute("aria-pressed","false");
  });

  document.querySelectorAll("form").forEach(form=>{
    const serverValidation=form.hasAttribute("data-server-validation");
    if(!serverValidation){
      form.querySelectorAll("input[required],select[required],textarea[required]").forEach(field=>{
        field.addEventListener("blur",()=>{
          if(field.checkValidity())return;
          const message=field.validationMessage||"This field is required.";
          let error=field.parentElement?.querySelector("[data-field-error]");
          if(!error){
            error=document.createElement("div");
            error.className="error show";
            error.setAttribute("role","alert");
            error.dataset.fieldError="1";
            field.insertAdjacentElement("afterend",error);
          }
          error.textContent=message;
          window.UI.announce(message);
        });
        field.addEventListener("input",()=>{
          const error=field.parentElement?.querySelector("[data-field-error]");
          if(field.checkValidity()&&error)error.remove();
        });
      });
    }
  });
})();
