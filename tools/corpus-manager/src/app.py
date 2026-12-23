"""Roundup Plus · private desktop corpus manager."""
import tkinter as tk
from tkinter import ttk, messagebox, simpledialog
from tkinter.scrolledtext import ScrolledText
from collections import Counter

from dialogs import NAVY, TEAL, button, code, exports, form, job, setup, style, wizard
from exporter import counts
from preparation import metrics
from store import BOXES, CATEGORIES, CLASSES, GOALS, SETS, STATES, Store

COLUMNS = dict(subject=("Betreff",210),name=("Absender",140),label=("Klasse",115),
               state=("Prüfstatus",125),dataset=("Bestand",115),date=("Datum",165),
               address=("Adresse",190),domain=("Domain",145),category=("Kategorie",135),
               attachments=("Anhänge",75),groups=("Gruppen",240))
MAP = dict(label=CLASSES,state=STATES,dataset=SETS)
FIELDS = dict(label="Klasse",state="Prüfstatus",dataset="Bestand",category="Hauptkategorie",
              box="Postfach",tags="Tags · mit Komma",folder="Ordner",period="Zeitraum",notes="Private Notiz")
HELP = """Dateien oder einen EML-Ordner importieren. Links filtern, in der Mitte auswählen.
Strg / Umschalt für mehrere Zeilen. Spaltenköpfe sortieren.

In der Tabelle bestätigen L, S und P die jeweilige Klasse. U markiert zur Prüfung.
N / B blättern. D / V weisen den Bestand unabhängig zu.
Bearbeiten ändert weitere Felder. Bei Konflikten die Klasse ausdrücklich festlegen.

Nur lesbare, bestätigte und konfliktfreie Fälle gehen in den Benchmark.
Gruppen sind Hinweise. Authentifizierung ist ungeprüft. Der PHP-Parser entscheidet.
Eingefrorene Validierung nicht zur Regelentwicklung nutzen.

Sicherungen und Exporte liegen im privaten Arbeitsordner. Die Daten sind unverschlüsselt."""


def matches(row, query):
    return not query or any(query in str(row[k]).casefold() for k in
                            ("subject","name","address","domain","category","tags","period","folder","groups"))


def table(parent, columns):
    frame = ttk.Frame(parent)
    frame.pack(fill="both",expand=True)
    view = ttk.Treeview(frame,columns=list(columns),show="headings",height=6)
    for k,(title,width) in columns.items():
        view.heading(k,text=title,anchor="w")
        view.column(k,width=width,minwidth=55,stretch=False)
    y = ttk.Scrollbar(frame,command=view.yview)
    x = ttk.Scrollbar(frame,orient="horizontal",command=view.xview)
    view.configure(yscrollcommand=y.set,xscrollcommand=x.set)
    y.pack(side="right",fill="y")
    x.pack(side="bottom",fill="x")
    view.pack(fill="both",expand=True)
    return view


def actions(parent, items):
    bar = ttk.Frame(parent)
    bar.pack(fill="x")
    for title,fn in items:
        button(bar,title,fn)
    return bar


class App:
    def __init__(self,root,store):
        self.root,self.s = root,store
        root.title("Roundup Plus · Corpus Manager 2.4.6g")
        root.geometry(f"{min(1480,root.winfo_screenwidth()-60)}x{min(870,root.winfo_screenheight()-90)}")
        root.minsize(1000,620)
        root.report_callback_exception = lambda t,v,b:messagebox.showerror("Vorgang fehlgeschlagen",str(v))
        top = tk.Frame(root,bg=NAVY)
        top.pack(fill="x")
        tk.Label(top,text="ROUNDUP  +    /    Corpus Manager",font=("Segoe UI",15,"bold"),
                 bg=NAVY,fg="white",padx=18,pady=12).pack(side="left")
        tk.Label(top,text="●  Lokal    ·    Offline     ",bg=NAVY,fg="#86e4cc").pack(side="right")
        from workspace import Workspace
        actions(root,[("Übersicht",self.dashboard),("Nachrichten",self.browse),("Aufbereitung",lambda:Workspace(self)),
                      ("+ Dateien",lambda:wizard(self)),("+ Ordner",lambda:wizard(self,True)),
                      ("Export",lambda:exports(self)),("Sichern",lambda:self.run("Sicherung",self.s.backup)),
                      ("Validierung sperren",self.freeze),("Einstellungen",self.settings),
                      ("Hilfe",lambda:messagebox.showinfo("Kurzhilfe",HELP))])
        self.status = ttk.Label(root,padding=6)
        self.status.pack(side="bottom",fill="x")
        self.home = ttk.Frame(root,padding=16)
        self.main = ttk.Panedwindow(root,orient="horizontal")
        left,mid,right = [ttk.Frame(self.main,padding=5) for _ in range(3)]
        for pane,weight in zip((left,mid,right),(0,3,2)):
            self.main.add(pane,weight=weight)
        self.nav = ttk.Treeview(left,show="tree",selectmode="browse")
        self.nav.column("#0",width=207)
        scroll = ttk.Scrollbar(left,command=self.nav.yview)
        scroll.pack(side="right",fill="y")
        self.nav.configure(yscrollcommand=scroll.set)
        self.nav.pack(fill="both",expand=True)
        self.nav.bind("<<TreeviewSelect>>",self.choose)
        bar = ttk.Frame(mid)
        bar.pack(fill="x",pady=4)
        ttk.Label(bar,text="Suchen   ").pack(side="left")
        self.search = ttk.Entry(bar,width=16)
        self.search.pack(side="left",fill="x",expand=True)
        self.search.bind("<Return>",lambda e:self.draw())
        button(bar,"Anwenden",self.draw)
        button(bar,"Alle",self.reset)
        self.view = table(mid,COLUMNS)
        self.main.bind("<Map>",lambda e:root.after_idle(self.layout))
        for k in COLUMNS:
            self.view.heading(k,command=lambda field=k:self.sort(field))
        self.view.bind("<<TreeviewSelect>>",self.show)
        self.view.bind("<KeyPress>",self.key)
        self.view.bind("<Double-1>",lambda e:self.edit() if self.view.identify_region(e.x,e.y)=="cell" else None)
        self.caption = ttk.Label(right,text="Leseansicht",style="Title.TLabel",padding=(0,8))
        self.caption.pack(anchor="w")
        self.detail = ScrolledText(right,wrap="word",width=39,height=8,font=("Segoe UI",10),
                                   relief="flat",padx=14,pady=10,fg=NAVY,state="disabled")
        self.detail.pack(fill="both",expand=True)
        actions(right,[(t,lambda k=k:self.classify(k)) for k,t in
                       zip("lspu",("Legitim","Spam","Phishing","Unklar"))])
        actions(right,[("Bearbeiten",self.edit),("Rückgängig",self.undo)])
        self.auto = tk.BooleanVar(value=True)
        ttk.Checkbutton(right,text="Nach Klasse weiterblättern",variable=self.auto).pack(anchor="w")
        self.order,self.reverse = "date",True
        self.active = "Alle Nachrichten"
        self.refresh()
        self.dashboard()

    def layout(self):
        width = self.main.winfo_width()
        self.main.sashpos(0,225)
        self.main.sashpos(1,width-max(365,int(width*.32)))

    def run(self,title,operation):
        def done(value):
            self.refresh()
            messagebox.showinfo(title,value)
        job(self.root,title,operation,done)

    def refresh(self):
        self.rows = {r["sha"]:r for r in self.s.rows()}
        self.categories = sorted(set(CATEGORIES)|{r["category"] for r in self.rows.values() if r["category"]})
        self.nav.delete(*self.nav.get_children())
        self.filters = {}

        def add(text,fn,parent=""):
            key = parent+"/"+text if parent else text
            self.filters[key] = fn
            self.nav.insert(parent,"end",key,text=text)
        add("Alle Nachrichten",lambda r:True)
        for k,title in SETS.items():
            add(title,lambda r,k=k:r["dataset"]==k)
            if k!="inbox":
                add("Legitim",lambda r,k=k:r["dataset"]==k and r["label"]=="legitimate",title)
                add("Spam & Phishing",lambda r,k=k:r["dataset"]==k and r["label"] in ("spam","phishing"),title)
        for title,fn in [("Unklassifiziert",lambda r:r["label"]=="unclassified"),
                         ("Unklar",lambda r:r["label"]=="uncertain"),
                         ("Dubletten",lambda r:r["copies"]>1),("Konflikte",lambda r:r["conflict"]),
                         ("Überschneidungen",lambda r:r["overlap"]),("Ohne Vorschau",lambda r:not r["valid"])]:
            add(title,fn)
        for title,field,values in [("Prüfstatus","state",STATES),("Klassen","label",CLASSES),
                                   ("Postfächer","box",{x:x for x in BOXES[1:]}),
                                   ("Kategorien","category",{x:x for x in self.categories})]:
            add(title,lambda r:True)
            for k,label in values.items():
                add(label,lambda r,k=k,f=field:r[f]==k,title)
        add("Gruppen",lambda r:r["groups"])
        for group in sorted({g for r in self.rows.values() for g in r["groups"]}):
            add(group,lambda r,g=group:g in r["groups"],"Gruppen")
        add("Importe",lambda r:True)
        batches = {}
        for sha,batch in self.s.db.execute("SELECT sha,batch FROM sources ORDER BY batch DESC"):
            batches.setdefault(batch,set()).add(sha)
        for batch,ids in batches.items():
            add(batch,lambda r,ids=ids:r["sha"] in ids,"Importe")
        if self.active not in self.filters:
            self.active = "Alle Nachrichten"
        self.nav.selection_set(self.active)
        self.draw()
        if self.home.winfo_manager():
            self.dashboard()

    def choose(self,event):
        if self.nav.selection() and self.active!=self.nav.selection()[0]:
            self.active = self.nav.selection()[0]
            self.draw()

    def reset(self):
        self.search.delete(0,"end")
        self.active = "Alle Nachrichten"
        self.nav.selection_set(self.active)
        self.draw()

    def sort(self,key):
        self.reverse = not self.reverse if key==self.order else False
        self.order = key
        self.draw()

    def draw(self):
        query = self.search.get().casefold().strip()
        selected = self.view.selection()
        self.view.delete(*self.view.get_children())
        self.visible = [r for r in self.rows.values() if self.filters[self.active](r) and matches(r,query)]
        self.visible.sort(key=lambda r:str(r[self.order]).casefold(),reverse=self.reverse)
        for r in self.visible:
            values = [MAP[k][r[k]] if k in MAP else ", ".join(r[k]) if k=="groups" else str(r[k])[:256]
                      for k in COLUMNS]
            self.view.insert("","end",r["sha"],values=values)
        self.select(selected[0] if selected else "")
        self.show()

    def select(self,sha):
        if self.visible:
            if not sha or not self.view.exists(sha):
                sha = self.visible[0]["sha"]
            self.view.selection_set(sha)
            self.view.focus(sha)
            self.view.see(sha)

    def show(self,*args):
        if not self.main.winfo_manager():
            return
        ids = self.view.selection()
        self.status.config(text=f"{self.active}    ·    {len(self.visible)} Treffer    ·    {len(ids)} ausgewählt    |    {self.s.path.name}")
        self.detail.config(state="normal")
        self.detail.delete("1.0","end")
        self.caption.config(text="Leseansicht")
        if ids:
            r = self.rows[ids[0]]
            self.caption.config(text="Klassenkonflikt" if r["conflict"] else
                                "Benchmark gesperrt" if not r["valid"] else
                                f"{CLASSES[r['label']]}  ·  {STATES[r['state']]}")
            info = "  ·  ".join(filter(None,[SETS[r["dataset"]],r["category"],r["box"],r["tags"]]))
            self.detail.insert("end",info+"\n"+r["notes"]+"\n"+self.s.detail(ids[0]))
        self.detail.config(state="disabled")

    def browse(self):
        self.home.pack_forget()
        self.main.pack(fill="both",expand=True)
        self.show()
        self.root.after_idle(self.layout)
        self.view.focus_set()

    def dashboard(self):
        self.main.pack_forget()
        for w in self.home.winfo_children():
            w.destroy()
        self.home.pack(fill="both",expand=True)
        rows = list(self.rows.values())
        stats = counts(rows)
        if self.s.analysis:
            stats.update(metrics(self.s.analysis))
        else:
            stats["Aufbereitung"] = "Starten"
        cards = ttk.Frame(self.home)
        cards.pack(fill="x")
        for i,k in enumerate(("Importiert","Eindeutig","Dubletten","Bestätigt","Entwicklung","Validierung")):
            cards.columnconfigure(i,weight=1)
            tile = tk.Frame(cards,bg="white",padx=14,pady=8)
            tile.grid(row=0,column=i,sticky="ew",padx=4)
            tk.Label(tile,text=k,fg=NAVY,bg="white").pack(anchor="w")
            tk.Label(tile,text=stats[k],font=("Segoe UI",19,"bold"),fg=TEAL,bg="white").pack(anchor="w")
        body = ttk.Panedwindow(self.home,orient="horizontal")
        body.pack(fill="both",expand=True,pady=14)

        def section(title,cols):
            pane = ttk.Frame(body,padding=4)
            body.add(pane,weight=1)
            ttk.Label(pane,text=title,style="Title.TLabel",padding=(0,8)).pack(anchor="w")
            return table(pane,dict(enumerate(cols)))
        goals = section("Legitim · bestätigt",[("Hauptkategorie",270),("Entw.",70),("Valid.",70),("Ziel je",70)])
        targets = self.s.get("goals",[g[0] for g in GOALS])
        totals = Counter()
        for dataset,category,n in self.s.db.execute("""SELECT dataset,category,count(*) FROM mail
            WHERE state='confirmed' AND label='legitimate' AND conflict=0 AND valid=1 GROUP BY dataset,category"""):
            group = next((i for i,g in enumerate(GOALS) if category in g[1:]),len(GOALS)-1 if category else -1)
            totals[dataset,group] += n
        for i,(_, *cats) in enumerate(GOALS):
            goals.insert("","end",values=(" / ".join(cats),totals["development",i],totals["validation",i],targets[i]))
        goals.insert("","end",values=("Gesamt",*(sum(v for (d,_),v in totals.items() if d==ds)
                     for ds in ("development","validation")),sum(targets)))
        goals.insert("","end",values=("Ohne Kategorie",totals["development",-1],totals["validation",-1],"–"))
        summary = section("Prüfstand",[("Merkmal",210),("Anzahl",70)])
        for k,v in stats.items():
            if k not in ("Importiert","Eindeutig","Dubletten","Entwicklung","Validierung","Eingang"):
                summary.insert("","end",values=(k,v))
        dist = section("Entwicklung",[("Verteilung",200),("Anzahl",70)])
        for field,title in [("box","Postfach"),("period","Zeitraum"),("domain","Domain")]:
            freq = Counter((r[field] or (r["date"][:7] if field=="period" else "") or "–")
                           for r in rows if r["dataset"]=="development")
            for value,n in freq.most_common():
                dist.insert("","end",values=(title+" · "+value,n))
        self.status.config(text=("Validierung eingefroren" if self.s.get("frozen") else "Validierung offen")+"    |    "+self.s.path.name)

    def settings(self):
        targets = self.s.get("goals",[g[0] for g in GOALS])
        boxes = self.s.get("boxes",{})
        fields = [(" / ".join(g[1:]),str(n),None) for g,n in zip(GOALS,targets)]
        opts = form(self.root,"Ziele und private Postfachadressen",fields+[(x,boxes.get(x,""),None) for x in BOXES[1:]])
        if opts:
            if not all(opts[k].isdecimal() and len(opts[k])<=8 for k,_,_ in fields):
                messagebox.showerror("Ziele","Ganze Zahlen von 0 bis 99999999 eingeben.")
                return
            self.s.configure("goals",[int(opts[k]) for k,_,_ in fields])
            self.s.configure("boxes",{k:opts[k] for k in BOXES[1:]})
            self.dashboard()

    def freeze(self):
        if messagebox.askyesno("Validierung einfrieren","Gesamte Validierung sperren? Änderungen benötigen einen dokumentierten Grund."):
            self.s.freeze()
            self.refresh()

    def key(self,e):
        if e.state & 12:
            return
        k = e.keysym.lower()
        if k and k in "lspu":
            self.classify(k)
        elif k and k in "dv":
            self.apply(dict(dataset="development" if k=="d" else "validation"))
        elif k and k in "nb":
            self.select(self.neighbor(k=="n"))
        else:
            return
        return "break"

    def neighbor(self,forward=True):
        current = self.view.focus()
        return (self.view.next(current) if forward else self.view.prev(current)) or current

    def classify(self,k):
        self.apply(dict(label=dict(l="legitimate",s="spam",p="phishing",u="uncertain")[k],
                        state="review" if k=="u" else "confirmed"),self.auto.get())

    def edit(self):
        ids = self.view.selection()
        if not ids:
            return
        row = self.rows[ids[0]]
        fields = []
        same = "— unverändert —"
        for k,title in FIELDS.items():
            options = [same,*MAP[k].values()] if k in MAP else [same,*BOXES] if k=="box" else None
            if k=="category":
                options = [same,"",*self.categories]
            default = same if options or len(ids)>1 or row["locked"] else row[k]
            fields.append((title,default,options))
        opts = form(self.root,f"{len(ids)} ausgewählt",fields+[("Neue Kategorie","",None)])
        if opts:
            patch = {k:code(MAP[k],opts[t]) if k in MAP else opts[t] for k,t in FIELDS.items()
                     if opts[t]!=same and (k in MAP or len(ids)>1 or opts[t]!=row[k])}
            if opts["Neue Kategorie"]:
                patch["category"] = opts["Neue Kategorie"]
            if patch:
                self.apply(patch)

    def apply(self,patch,advance=False):
        ids = self.view.selection()
        if not ids:
            return
        if any(self.rows[x]["dataset"]=="validation" and self.rows[x]["state"]!="confirmed" for x in ids):
            if patch.get("state")=="confirmed" or "label" in patch:
                messagebox.showinfo("Unabhängige Sichtung","Unter Aufbereitung → Validierung einzeln prüfen.")
                return
        if len(ids)>1 and (patch.get("state")=="confirmed" or "label" in patch):
            messagebox.showinfo("Gruppenprüfung","Bitte unter Aufbereitung die Gruppe prüfen.")
            return
        dest = self.neighbor() if advance and len(ids)==1 else ids[0]
        locked = self.s.get("frozen") and (patch.get("dataset")=="validation" or any(self.rows[x]["locked"] for x in ids))
        reason = ""
        if locked:
            reason = simpledialog.askstring("Gesperrt","Grund für die Korrektur der Validierung")
            if not reason or not reason.strip():
                return
        if locked or len(ids)>1 or any(self.rows[x]["state"]=="confirmed" or self.rows[x]["conflict"] for x in ids):
            changes = "\n".join(FIELDS[k]+" → "+MAP.get(k,{}).get(v,v) for k,v in patch.items())
            if not messagebox.askyesno("Änderung bestätigen",f"{len(ids)} Nachricht(en)\n{changes}\n\nÜbernehmen?"):
                return
        self.s.change(ids,patch,reason,True)
        self.refresh()
        self.select(dest)
        self.view.focus_set()

    def undo(self):
        self.s.undo()
        self.refresh()


def main():
    root = tk.Tk()
    style(root)
    root.title("Corpus Manager · Einrichtung")

    def start(path,panel):
        try:
            store = Store(path)
        except Exception as exc:
            messagebox.showerror("Arbeitsordner",str(exc))
            return
        panel.destroy()
        root.app = App(root,store)

    setup(root,start)
    root.mainloop()


if __name__=="__main__":
    main()
