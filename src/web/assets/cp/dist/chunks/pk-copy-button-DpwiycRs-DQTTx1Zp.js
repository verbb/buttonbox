import{B as e,L as l,M as n,N as c,P as i,a,j as o,k as s,r,t,y,z as d}from"./has-slot-DJv86HKx-DARL1nDP.js";var f=class extends Event{constructor(e){super(`pk-copy`,{bubbles:!0,cancelable:!1,composed:!0}),this.detail={value:e}}},p=class extends Event{constructor(){super(`pk-copy-error`,{bubbles:!0,cancelable:!1,composed:!0})}};function m(e){return h.apply(this,arguments)}function h(){return(h=d(function*(e){yield navigator.clipboard.writeText(e)})).apply(this,arguments)}var g,_=e`
    @layer pk-component {
        :host {
            display: inline-block;
        }

        /* Match React CopyButton size="icon" — square, no horizontal padding. */
        pk-button::part(base) {
            padding-inline: 0;
            width: var(--pk-btn-height-default);
            min-width: var(--pk-btn-height-default);
            border-color: var(--pk-copy-button-border-color);
            border-radius: var(--pk-copy-button-radius);
            background: var(--pk-copy-button-background);
            color: var(--pk-copy-button-color);
        }

        pk-button::part(base):hover:not(:disabled) {
            border-color: var(
                --pk-copy-button-hover-border-color,
                var(--pk-copy-button-border-color)
            );
            background: var(--pk-copy-button-hover-background);
            color: var(--pk-copy-button-hover-color, var(--pk-copy-button-color));
        }

        /*
         * In-control trailing action (slot=end on pk-input, etc.): same family as
         * combobox expand/clear and image-browser clear — flex-reserved hit box
         * flush to the field edge, glyph sized via --pk-input-decoration-size.
         */
        :host([slot='end']) {
            display: inline-flex;
            align-self: stretch;
            height: auto;
            /* size=none buttons resolve --pk-btn-icon-size: 1em against this. */
            font-size: var(--pk-input-decoration-size, 0.75rem);
        }

        :host([slot='end']) pk-button {
            display: flex;
            height: 100%;
        }

        :host([slot='end']) pk-button::part(base) {
            box-sizing: border-box;
            width: calc(
                var(--pk-input-decoration-size, 0.75rem) + var(--pk-input-padding-inline, 8px)
            );
            min-width: calc(
                var(--pk-input-decoration-size, 0.75rem) + var(--pk-input-padding-inline, 8px)
            );
            height: 100%;
            min-height: 100%;
            padding: 0;
            border-width: 0;
            border-radius: 0;
            background: transparent;
            color: var(--pk-color-gray-600);
        }

        :host([slot='end']) pk-button::part(base):hover:not(:disabled) {
            color: var(--pk-color-gray-800);
        }
    }
`,v=a(r.check).replace(`<svg`,`<svg slot="start" part="success-icon"`),u=a(r.copy).replace(`<svg`,`<svg slot="start" part="copy-icon"`),b=2e3,x=(g=class extends n{constructor(...e){super(...e),this.hasSlotController=new t(this,`icon`),this.value=``,this.from=``,this.disabled=!1,this.variant=`transparent`,this.ariaLabel=`Copy`,this.copiedLabel=`Copied`,this.copied=!1,this.resetCopied=()=>{this.copied=!1}}disconnectedCallback(){window.clearTimeout(this.resetTimer),super.disconnectedCallback()}scheduleReset(){window.clearTimeout(this.resetTimer),this.resetTimer=window.setTimeout(this.resetCopied,b)}copy(){var e=this;return d(function*(){if(e.disabled)return;let l=function(e,l,n){var c,i;if(!l)return n||null;let a=l.includes(`.`),o=l.includes(`[`)&&l.includes(`]`),s=l,r=``;a?[s,r]=l.trim().split(`.`):o&&([s,r]=l.trim().replace(/\]$/,``).split(`[`));let t=`getElementById`in e?e.getElementById(s):null;if(!t)return null;if(o)return(c=t.getAttribute(r))==null?``:c;if(a){let e=t[r];return e==null?``:String(e)}return(i=t.textContent)==null?``:i}(e.getRootNode(),e.from,e.value);if(l==null||l===``)e.dispatchEvent(new p);else try{yield m(l),e.copied=!0,e.scheduleReset(),e.dispatchEvent(new f(l))}catch(l){e.dispatchEvent(new p)}})()}render(){let e=this.getAttribute(`slot`)===`end`;return l`
            <pk-button
                part="button"
                variant=${e?`none`:this.variant}
                size=${e?`none`:`default`}
                ?icon=${e}
                aria-label=${this.copied?this.copiedLabel:this.ariaLabel}
                ?disabled=${this.disabled}
                @click=${this.copy}
            >
                ${this.copied?y(v):this.hasSlotController.test(`icon`)?l`<slot name="icon" slot="start"></slot>`:y(u)}
            </pk-button>
        `}},g.styles=_,g);c([o()],x.prototype,`value`,void 0),c([o()],x.prototype,`from`,void 0),c([o({type:Boolean,reflect:!0})],x.prototype,`disabled`,void 0),c([o({reflect:!0})],x.prototype,`variant`,void 0),c([o({attribute:`aria-label`})],x.prototype,`ariaLabel`,void 0),c([o({attribute:`copied-label`})],x.prototype,`copiedLabel`,void 0),c([s()],x.prototype,`copied`,void 0),x=c([i(`pk-copy-button`)],x);export{f as n,m as r,p as t};
//# sourceMappingURL=pk-copy-button-DpwiycRs-DQTTx1Zp.js.map