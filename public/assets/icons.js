'use strict';
const iconNames=new Set(['dashboard','inbox','tasks','notes','calendar','school','projects','orders','clients','invoices','history','settings','search','menu','theme','logout']);
function icon(name){return iconNames.has(name)?`<svg class="icon" aria-hidden="true" focusable="false"><use href="/assets/icons.svg#${name}"></use></svg>`:'';}
