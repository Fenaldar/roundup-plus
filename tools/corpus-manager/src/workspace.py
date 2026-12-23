"""German review workspace. A modal window keeps the backing snapshot stable."""
import tkinter as tk
from tkinter import ttk, messagebox
from tkinter.scrolledtext import ScrolledText
from collections import Counter

from dialogs import form, code, job, button, NAVY, TEAL
from store import CLASSES, STATES, SETS, BOXES
from dataset_split import plan, MODES
from preparation import QUEUE, SAMPLE, metrics, grouped, control, partition, sample

ALL = "Alle"
LABELS = {k:v for k,v in CLASSES.items() if k!="unclassified"}


def summarize(values):
    return " · ".join(f"{n} × {k}" for k,n in Counter(values).items())


from assistant_ui import Guided
from review import READY, JOINT


class Workspace(Guided):
    def __init__(self,app):
        from app import table,actions
        self.app,self.s = app,app.s
        w = self.w = tk.Toplevel(app.root)
        w.title("Automatische Aufbereitung · Corpus Manager")
        w.geometry(f"{min(1470,w.winfo_screenwidth()-60)}x{min(870,w.winfo_screenheight()-90)}")
        w.transient(app.root)
        w.grab_set()
        w.protocol("WM_DELETE_WINDOW",self.close)
        self.lens = "Vorlagen"
        self.filters = {}
        self.subset = None
        self.overrides = {}
        self.banner = tk.Label(w,bg=NAVY,fg="white",font=("Segoe UI",11,"bold"),justify="left",padx=14,pady=12,anchor="w")
        self.banner.pack(fill="x")
        self.toolbar()
        self.banner.bind("<Double-1>",lambda e:self.diagnose())
        bar = actions(w,[("Analysieren / fortsetzen",self.run),("Bestände aufteilen",self.split),
                         ("Diagnose g / h",self.diagnose),("Filter …",self.filter),("Alle anzeigen",self.reset),("Stichprobe",self.draw_sample),
                         ("Vorschlagsregeln",self.rules),("Rückgängig",self.undo)])
        button(bar,"Zurück",self.close)
        line = ttk.Frame(w)
        line.pack(fill="x",pady=3)
        ttk.Label(line,text="  Prüfwarteschlange   ").pack(side="left")
        self.queue = ttk.Combobox(line,values=[ALL,*QUEUE],state="readonly",width=27)
        self.queue.set(ALL)
        self.queue.pack(side="left")
        self.queue.bind("<<ComboboxSelected>>",lambda e:self.draw())
        button(line,"Plausible auswählen",self.plausible)
        self.expert = line
        self.note = ttk.Label(line,foreground=TEAL)
        self.note.pack(side="left",padx=8)
        panes = self.panes = ttk.Panedwindow(w,orient="vertical")
        panes.pack(fill="both",expand=True,padx=10,pady=6)
        top = ttk.Frame(panes)
        bottom = ttk.Panedwindow(panes,orient="horizontal")
        panes.add(top,weight=2)
        panes.add(bottom,weight=3)
        self.groups = table(top,dict(area=("Prüfung",236),n=("Anzahl",66),sender=("Absender",175),
            topic=("Muster",176),label=("Vorschlag",100),cat=("Kategorie",148),level=("Klasse · Vertrauen / Ähnlichkeit",250),
            refs=("Belege",65),diff=("Auffällig",74),conf=("Konflikte",78),gid=("Gruppe",100),
            date=("Zeitraum",200),reason=("Begründung",600)))
        self.groups.bind("<<TreeviewSelect>>",self.open_group)
        left,right = ttk.Frame(bottom),ttk.Frame(bottom)
        bottom.add(left,weight=1)
        bottom.add(right,weight=1)
        actions(left,[("Aufteilen",lambda:self.mark("Teilen")),("Zurückstellen",lambda:self.mark("Zurückstellen")),
                      ("Fortsetzen",lambda:self.mark("Fortsetzen")),("Fehler melden",self.error)])
        self.members = table(left,dict(subject=("Nachricht",235),date=("Datum",98),box=("Postfach",80),
                       folder=("Ordner",108),state=("Status",110),sha=("SHA-256",180)))
        self.members.bind("<<TreeviewSelect>>",self.show)
        actions(right,[("Einzeln prüfen …",self.review),("Vorschlag ändern",self.override),
                       ("Aus Gruppe nehmen",lambda:self.mark("Teilen",True))])
        self.text = ScrolledText(right,wrap="word",width=50,height=10,padx=10,pady=8,fg=NAVY,
                                 font=("Segoe UI",10),state="disabled")
        self.text.pack(fill="both",expand=True)
        self.rows = []
        self.index = {}
        if self.s.analysis:
            self.ready()
        else:
            w.after_idle(self.run)

    def close(self):
        self.w.destroy()
        self.app.refresh()

    def run(self):
        job(self.w,"Lokale Analyse",self.s.analyze,lambda _:self.ready())

    def diagnose(self):
        from diagnosis import compare
        if self.current():
            job(self.w,"Auffälligkeiten analysieren",lambda progress:compare(self.s,progress),self.report)

    def report(self,result):
        from tkinter import filedialog
        from app import table
        from diagnosis import render, pending
        from inputs import local
        win = tk.Toplevel(self.w)
        win.title("Auffälligkeiten analysieren · offene Entwicklung")
        win.geometry(f"{min(1120,self.w.winfo_screenwidth()-60)}x{min(700,self.w.winfo_screenheight()-90)}")
        win.transient(self.w)
        win.grab_set()
        ttk.Label(win,padding=10,text="g* hatte keine Prioritäten. Typen rückblickend geschätzt. "
                  "Die Sichtungen je Ursache überlappen sich.").pack(anchor="w")
        bar = ttk.Frame(win,padding=6)
        bar.pack(fill="x")
        items = pending(self.rows)
        causes = sorted({c for r in items.values() for c in r["codes"]})
        choice = ttk.Combobox(bar,state="readonly",values=causes,width=23)
        choice.pack(side="left")
        if causes:
            choice.current(0)

        def close():
            win.destroy()
            self.w.grab_set()

        def apply_filter():
            code = choice.get()
            if code:
                close()
                self.area.set("Arbeitsliste")
                self.filters = {}
                self.queue.set(ALL)
                self.lens = "Vorlagen"
                self.subset = {sha for sha,r in items.items() if code in r["codes"]}
                self.draw()
                self.banner.config(text=self.banner.cget("text")+" · Filter "+code)

        def save(fmt):
            path = filedialog.asksaveasfilename(parent=win,initialfile="Diagnose-246h."+fmt,
                    defaultextension="."+fmt,filetypes=[(fmt.upper(),"*."+fmt)])
            if path:
                try:
                    with open(local(path,private=True),"x",encoding="utf-8-sig",newline="") as out:
                        out.write(render(result,fmt))
                except (OSError,ValueError) as exc:
                    messagebox.showerror("Neuen Dateinamen wählen",str(exc),parent=win)

        button(bar,"Nachrichten filtern",apply_filter)
        button(bar,"Markdown",lambda:save("md"))
        button(bar,"CSV",lambda:save("csv"))
        button(bar,"Schließen",close)
        win.protocol("WM_DELETE_WINDOW",close)
        view = table(win,dict(section=("Bereich",190),g=("2.4.6g*",85),h=("2.4.6h",85),
                               metric=("Kennzahl / Ursache",850)))
        for section,key,g,h in result:
            view.insert("","end",values=(section,g,h,key))

    def ready(self):
        self.batches = self.s.db.execute("SELECT COUNT(*) FROM history WHERE reason='Prüfgruppen bestätigt'").fetchone()[0]
        previous = grouped(self.rows)
        current = grouped(self.s.analysis)
        def signature(group):
            return [(r["sha"],r["proposal"],r["suggested"],r["joint"]) for r in group]
        self.staged = {k:v for k,v in self.staged.items() if k in current and
                       signature(previous[k])==signature(current[k]) and set(v)==set(current[k][0]["sample_ids"])}
        self.rows = self.s.analysis
        self.index = {r["sha"]:r for r in self.rows}
        self.overrides.clear()
        self.draw()

    def reset(self):
        self.lens = "Vorlagen"
        self.filters = {}
        self.subset = None
        self.queue.set(ALL)
        self.draw()

    def filter(self):
        fields = [("Postfach",ALL,[ALL,*BOXES]),("Kategorie",ALL,[ALL,*self.app.categories]),
                  ("Klasse",ALL,[ALL,*CLASSES.values()]),("Status",ALL,[ALL,*STATES.values()]),
                  ("Gruppierung",self.lens,["Vorlagen","Adresse","Domain","Betreff","Unterhaltung","Kampagne","Text","MIME und Anhänge","Linkdomains"]),
                  ("Gruppe beginnt mit","",None),("Von · JJJJ-MM-TT","",None),("Bis · JJJJ-MM-TT","",None)]
        opts = form(self.w,"Prüfung eingrenzen",fields)
        if opts:
            self.lens = opts.pop("Gruppierung")
            self.filters = {k:v for k,v in opts.items() if v!=ALL and v}
            self.draw()

    def matches(self,r,queue):
        area = self.area.get()
        if area not in ("Arbeitsliste","Expertenansicht"):
            actual = READY if r["gid"] in self.staged else JOINT if r["joint"] else r["area"]
            if area!=actual or r["dataset"]!="development":
                return False
        if self.subset is not None and r["sha"] not in self.subset:
            return False
        if queue!=ALL and QUEUE[r["queue"]]!=queue:
            return False
        f = self.filters
        label = r["label"] if r["state"]=="confirmed" else r["proposal"]
        values = {"Postfach":r["box"],"Kategorie":r["category"] or r["suggested"],
                  "Klasse":CLASSES[label],"Status":STATES[r["state"]]}
        return (all(values[k]==f.get(k,v) for k,v in values.items())
                and r["gid"].startswith(f.get("Gruppe beginnt mit",""))
                and f.get("Von · JJJJ-MM-TT","")<=r["date"][:10]<=f.get("Bis · JJJJ-MM-TT","~"))

    def draw(self):
        self.groups.delete(*self.groups.get_children())
        self.members.delete(*self.members.get_children())
        self.show()
        if self.area.get()=="Expertenansicht":
            self.expert.pack(fill="x",before=self.panes)
        else:
            self.expert.pack_forget()
        self.save.config(text=f"Geprüfte bestätigen ({len(self.staged)})")
        queue = self.queue.get()
        self.data = grouped(r for r in self.rows if "gid" in r and self.matches(r,queue))
        if self.lens!="Vorlagen":
            from patterns import fingerprint
            field = {"Adresse":"address","Domain":"domain","Betreff":"topic","Unterhaltung":"thread",
                     "Kampagne":"campaign","Text":"similar","MIME und Anhänge":"structure","Linkdomains":"hosts"}[self.lens]
            combined = {}
            for group in self.data.values():
                for r in group:
                    key = fingerprint(r["dataset"],r[field] or r["sha"])
                    combined.setdefault(key,[]).append(r)
            self.data = combined
        stats = metrics(self.rows)
        seen = sum(map(len,self.staged.values()))
        planned = stats["Einzelprüfungen"]-seen
        self.banner.config(text=(
            f'Entwicklung   ·   {stats["offen (Entwicklung)"]} offen   ·   {stats["Prüfgruppen"]-len(self.staged)} offene Prüfgruppen   ·   '
            f'{planned} geplante Einzelprüfungen   ·   {stats["Auffälligkeiten"]} Auffälligkeiten\n'
            f'{stats["geplant gespart"]} durch Gruppenprüfung abdeckbar   ·   {seen} vorgemerkt gesichtet   ·   '
            f'{stats["einzeln bestätigt"]} individuell bestätigt   ·   {stats["nur gesammelt"]} nur gesammelt   ·   {self.batches} Sammelaktionen inkl. Rücknahmen'))
        self.note.config(text=f"{len(self.data)} Zeilen"+(" · gefiltert" if self.filters else "")+
                         (" · Stichprobe, keine Garantie" if self.subset is not None else ""))
        for gid,g in sorted(self.data.items(),key=lambda x:(x[1][0]["queue"],-len(x[1]))):
            g.sort(key=lambda r:r["date"])
            r = g[0]
            label,cat = self.overrides.get(gid,(r["proposal"],r["suggested"]))
            if self.lens!="Vorlagen":
                self.groups.insert("","end",gid,values=(self.lens,len(g),r["domain"] if self.lens=="Domain" else
                    f'{len({x["address"] for x in g})} Adresse(n)',r["topic"],"–","–","Nur Ansicht","–",
                    sum(bool(x["warnings"]) for x in g),sum(x["contradiction"] for x in g),gid[:10],
                    r["date"][:10]+" – "+g[-1]["date"][:10],"Nachrichten einzeln vergleichen"))
                continue
            if r["state"]=="confirmed":
                label,cat = r["label"],r["category"]
            if gid in self.staged:
                label,cat = next(iter(self.staged[gid].values()))
            self.groups.insert("","end",gid,values=(("Bereit zur Sammelbestätigung" if gid in self.staged else
                r["status"] if r["dataset"]=="development" and self.area.get()!="Expertenansicht" else QUEUE[r["queue"]]),
                len(g),r["domain"] if len({x["address"] for x in g})>1 else r["address"],r["topic"] or r["subject"],
                CLASSES[label] if not r["reserved"] else "–",cat,r["confidence"]+" / "+r["similarity"],r.get("support",r["refs"]),
                sum(bool(x["warnings"]) for x in g),sum(x["contradiction"] for x in g),gid[:10],
                r["date"][:10]+" – "+g[-1]["date"][:10],r["reason"]))
        if self.rows and not stats["offen (Entwicklung)"]:
            self.banner.config(text=self.banner.cget("text")+f'\nAbgeschlossen · {stats["nur gesammelt"]} Einzelprüfungen durch Gruppenprüfung eingespart')
        if self.data:
            self.groups.selection_set(self.groups.get_children()[0])

    def open_group(self,*_):
        ids = self.groups.selection()
        self.members.delete(*self.members.get_children())
        if ids:
            for r in self.data[ids[0]]:
                self.members.insert("","end",r["sha"],values=(r["subject"],r["date"][:10],r["box"],
                                    r["folder"],STATES[r["state"]],r["sha"][:16]))
            self.members.selection_set(self.members.get_children()[0])

    def show(self,*_):
        ids = self.members.selection()
        self.text.config(state="normal")
        self.text.delete("1.0","end")
        if ids:
            r = self.index[ids[0]]
            title = r["reason"]
            if not r["reserved"]:
                title = (f'{SETS[r["dataset"]]} · {STATES[r["state"]]} · {CLASSES[r["label"]]}'
                         f'   |   {r["gid"][:10]}\n'+title)
            if r["state"]=="confirmed":
                title = r["origin"]+" · "+CLASSES[r["label"]]+" · "+r["category"]+"\n"+title
            self.text.insert("end",("Einzelprüfungen · Stichprobe ohne Garantie\n" if r.get("joint") else "")+title+"\n\n"+self.s.detail(ids[0]))
        self.text.config(state="disabled")

    def current(self):
        if self.rows is not self.s.analysis or not self.rows or self.s.version()!=self.s.revision:
            messagebox.showinfo("Aufbereitung","Bitte Analyse fortsetzen.",parent=self.w)
            return False
        return True

    def plausible(self):
        if self.subset is not None or self.filters or self.lens!="Vorlagen":
            if not messagebox.askyesno("Gesamter Bestand","Filter und Stichprobe aufheben und alle plausiblen Gruppen auswählen?",parent=self.w):
                return
        self.area.set("Expertenansicht")
        self.reset()
        self.queue.set(QUEUE[0])
        self.draw()
        self.groups.selection_set(self.groups.get_children())

    def review(self):
        ids = self.members.selection()
        if not self.current() or len(ids)!=1:
            return
        r = self.index[ids[0]]
        validation = r["dataset"]=="validation"
        label,cat = self.overrides.get(r["gid"],(r["proposal"],r["suggested"]))
        if r["state"]=="confirmed":
            label,cat = r["label"],r["category"]
        opts = form(self.w,"Unabhängige Sichtung" if validation else "Einzelprüfung",[
            ("Fachliche Klasse","" if validation else CLASSES[label],LABELS.values()),
            ("Kategorie","" if validation else r["category"] or cat,self.app.categories),
            ("Begründung","",None)],"Ausdrücklich bestätigen")
        if not opts:
            return
        if not opts["Fachliche Klasse"] or not opts["Kategorie"] or (validation and not opts["Begründung"]):
            messagebox.showinfo("Sichtung","Klasse und Kategorie wählen. Bei Validierung die Begründung ergänzen.",parent=self.w)
            return
        if (r["state"]=="confirmed" or r["conflict"]) and not messagebox.askyesno(
                "Korrektur","Bisherige Entscheidung oder Konflikt ausdrücklich ersetzen?",parent=self.w):
            return
        label = code(CLASSES,opts["Fachliche Klasse"])
        self.s.change(ids,dict(label=label,category=opts["Kategorie"],state="review" if label=="uncertain" else "confirmed"),
                      ("Unabhängige Sichtung" if validation else "Einzelprüfung")+" · "+opts["Begründung"],True)
        self.run()

    def override(self):
        ids = self.groups.selection()
        if self.lens!="Vorlagen" or len(ids)!=1 or self.data[ids[0]][0]["queue"] in (8,9):
            return
        opts = form(self.w,"Bis zur Neuanalyse · nur zur Einzelprüfung",[
            ("Klasse","Unklar",LABELS.values()),("Kategorie","Sonstiges",self.app.categories)])
        if opts:
            self.staged.pop(ids[0],None)
            self.overrides[ids[0]] = (code(CLASSES,opts["Klasse"]),opts["Kategorie"])
            self.draw()
            self.groups.selection_set(ids)

    def mark(self,action,single=False):
        if not self.current():
            return
        ids = self.members.selection() if action=="Teilen" else [
            r["sha"] for gid in self.groups.selection() for r in self.data[gid]]
        if ids and any(self.index[x]["reserved"] for x in ids):
            messagebox.showinfo("Validierung","Nur unabhängige Einzelsichtung möglich.",parent=self.w)
            return
        if ids and (not single or len(ids)==1):
            partition(self.s,ids,action)
            self.run()

    def undo(self):
        self.s.undo()
        self.run()

    def error(self):
        if self.current() and self.members.selection() and messagebox.askyesno(
                "Stichprobenfehler","Vergleichbare Vorschläge sperren und neu bewerten? Bestätigungen bleiben erhalten.",parent=self.w):
            control(self.s,{self.index[x]["rule"] for x in self.members.selection()
                            if not self.index[x]["reserved"]},"Nachprüfen")
            self.reset()
            self.run()

    def draw_sample(self):
        opts = form(self.w,"Stichprobe aus sichtbaren Zeilen",[
            ("Verfahren",SAMPLE[1],SAMPLE),("Anzahl je Auswahl","2",None),("Startwert · leer für Zufall","246",None)])
        if opts:
            selected = sample([r for g in self.data.values() for r in g],opts["Verfahren"],
                              int(opts["Anzahl je Auswahl"]),opts["Startwert · leer für Zufall"])
            self.subset = {r["sha"] for r in selected}
            self.draw()

    def split(self):
        if not self.current():
            return
        modes = ("Nur Entwicklung",) if self.s.get("frozen") else MODES
        opts = form(self.w,"Nur Eingang aufteilen · Gruppen bleiben zusammen",[
            ("Verfahren",modes[min(1,len(modes)-1)],modes),("Entwicklung in %","50",None),("Validierung ab JJJJ-MM-TT","",None)])
        if opts:
            changes,skipped = plan(self.rows,opts["Verfahren"],int(opts["Entwicklung in %"]),
                                   opts["Validierung ab JJJJ-MM-TT"])
            summary = summarize(SETS[c["dataset"]] for c in changes.values())
            if skipped:
                self.subset = set(skipped)
                self.queue.set(ALL)
                self.filters = {}
                self.draw()
                self.note.config(text=f"{len(skipped)} unvereinbare Eingänge")
            if not changes:
                messagebox.showinfo("Aufteilung",f"Keine passenden Eingänge. {len(skipped)} zurückgestellt.",parent=self.w)
            elif messagebox.askyesno("Aufteilung",summary+f"\n{len(skipped)} unvereinbare Eingänge bleiben offen."
                    "\nDie Trennung bleibt auch nach Rückgängig für die Lernfreigabe verbindlich. Zuweisen?",parent=self.w):
                self.s._apply(changes,"Aufteilung · "+str(opts),False,expected=self.rows)
                self.run()

    def rules(self):
        from app import table,actions
        if not self.current():
            return
        win = tk.Toplevel(self.w)
        win.title("Lokale Vorschlagsregeln")
        win.transient(self.w)
        win.grab_set()
        ttk.Label(win,text="Absender und Vorlage · abgeleitet aus Einzelprüfungen der Entwicklung",padding=12).pack()
        def close():
            win.destroy()
            self.w.grab_set()
        win.protocol("WM_DELETE_WINDOW",close)
        def apply(action):
            ids = view.selection()
            if action=="Zurücksetzen":
                if not messagebox.askyesno("Regeln","Alle abgeleiteten Regeln entfernen?",parent=win):
                    return
            elif action=="Wiederaufbauen":
                action,ids = "Aktiv",()
            elif action!="Neu berechnen" and not ids:
                return
            close()
            if action!="Neu berechnen":
                control(self.s,ids,action)
            self.run()
        actions(win,[(title,lambda a=a:apply(a)) for a,title in [
            ("Aktiv","Aktivieren"),("Inaktiv","Deaktivieren"),("Gelöscht","Löschen"),
            ("Neu berechnen","Neu berechnen"),("Wiederaufbauen","Gelöschte neu ableiten"),("Zurücksetzen","Zurücksetzen")]])
        view = table(win,dict(sender=("Adresse",180),topic=("Betreffmuster",180),n=("Referenzen",95),
            yes=("Stützend",85),no=("Abweichend",110),time=("Berechnet",210),status=("Status",120)))
        for key,values in self.s.rules.items():
            view.insert("","end",key,values=values)
