import tkinter as tk
from tkinter import ttk, filedialog, messagebox
from threading import Event, Thread
from queue import SimpleQueue

from store import BOXES, CLASSES, SETS, restore
from exporter import export, report

NAVY = "#143148"
TEAL = "#006c68"


def button(parent, title, action, style="TButton"):
    b = ttk.Button(parent, text=title, command=action, style=style)
    b.pack(side="left", padx=3, pady=4)
    return b


def style(root):
    theme = ttk.Style(root)
    theme.theme_use("clam")
    theme.configure(".", font=("Segoe UI",10), background="#f2f5f8", foreground=NAVY)
    theme.configure("TButton", padding=(8,5), background="#e1eaf0", borderwidth=0)
    theme.configure("Accent.TButton", background=TEAL, foreground="white")
    theme.map("Accent.TButton", background=[("active","#005353")])
    theme.configure("Treeview", rowheight=29, background="white", fieldbackground="white", borderwidth=0)
    theme.configure("Treeview.Heading", padding=5, background="#e1eaf0", font=("Segoe UI",10,"bold"))
    theme.map("Treeview", background=[("selected",TEAL)], foreground=[("selected","white")])
    theme.configure("Title.TLabel", font=("Segoe UI",14,"bold"))


def form(root, title, fields, submit="Übernehmen"):
    previous = root.grab_current()
    win = tk.Toplevel(root)
    win.title(title)
    win.transient(root)
    pane = ttk.Frame(win,padding=18)
    pane.pack(fill="both",expand=True)
    ttk.Label(pane,text=title,style="Title.TLabel").grid(columnspan=2,sticky="w",pady=8)
    widgets = {}
    result = {}
    for i,(label,default,options) in enumerate(fields,1):
        ttk.Label(pane,text=label).grid(row=i,column=0,sticky="w",padx=5)
        if options is None:
            w = ttk.Entry(pane,width=34)
            w.insert(0,default)
        else:
            w = ttk.Combobox(pane,values=list(options),state="readonly",width=32)
            w.set(default)
        w.grid(row=i,column=1,pady=3)
        widgets[label] = w

    def finish():
        result.update({k:w.get().strip() for k,w in widgets.items()})
        win.destroy()

    bar = ttk.Frame(pane)
    bar.grid(columnspan=2,pady=7)
    button(bar,submit,finish,"Accent.TButton")
    button(bar,"Abbrechen",win.destroy)
    win.bind("<Escape>",lambda e: win.destroy())
    win.grab_set()
    root.wait_window(win)
    if previous and previous.winfo_exists():
        previous.grab_set()
    return result


def code(mapping, name):
    return next(k for k,v in mapping.items() if v==name)


def job(root, title, operation, done):
    previous = root.grab_current()
    win = tk.Toplevel(root)
    win.title(title)
    win.transient(root)
    win.grab_set()
    status = ttk.Label(win,text=title,padding=20,width=46)
    status.pack()
    bar = ttk.Progressbar(win,mode="indeterminate",length=310)
    bar.pack(padx=18,pady=8)
    bar.start()
    cancel = Event()
    win.protocol("WM_DELETE_WINDOW",cancel.set)
    ttk.Button(win,text="Abbrechen",command=cancel.set).pack(pady=12)
    result = SimpleQueue()
    counter = [0]

    def progress(i):
        if cancel.is_set():
            raise InterruptedError("Vorgang abgebrochen")
        counter[0] = i

    def work():
        try:
            result.put(operation(progress))
        except Exception as exc:
            result.put(exc)

    def poll():
        if result.empty():
            status.config(text="Abbruch läuft …" if cancel.is_set() else f"{title} · {counter[0]} verarbeitet")
            root.after(80,poll)
            return
        bar.stop()
        win.destroy()
        if previous and previous.winfo_exists():
            previous.grab_set()
        value = result.get()
        if isinstance(value,Exception):
            messagebox.showerror(title,str(value),parent=root)
        else:
            done(value)

    Thread(target=work,daemon=True).start()
    poll()


def wizard(app, folder=False):
    paths = ([filedialog.askdirectory(title="EML-Ordner · nur direkte Dateien")] if folder else
             filedialog.askopenfilenames(title="EML oder ZIP auswählen",filetypes=[("Nachrichten","*.eml *.zip")]))
    if not paths or not paths[0]:
        return
    opts = form(app.root,f"Import · {len(paths)} Auswahl(en)",[
        ("Vorläufige Klasse",CLASSES["unclassified"],CLASSES.values()),
        ("Postfach","",BOXES),("Ursprungsordner","",None),
        ("Automatisch analysieren","Ja" if app.s.get("automatic",True) else "Nein",["Ja","Nein"])],"Lokal importieren")
    if opts:
        app.s.configure("automatic",opts["Automatisch analysieren"]=="Ja")
        app.run("Import",lambda p: app.s.ingest(paths,code(CLASSES,opts["Vorläufige Klasse"]),
                                                opts["Postfach"],opts["Ursprungsordner"],p))


def exports(app):
    opts = form(app.root,"Privater Export",[
        ("Ausgabe","Benchmark",("Benchmark","Statistik","Inventar","Prüfungen")),
        ("Bestand · Benchmark","Entwicklung",("Entwicklung","Validierung")),
        ("Klasse · Benchmark","Beide",("Beide","Legitim","Spam")),
        ("Format · Benchmark","ZIP",("ZIP","EML")),
        ("Pro ZIP · Nachrichten","500",None),("Pro ZIP · MiB","128",None)],"Exportieren")
    if not opts:
        return
    mode = opts["Ausgabe"]
    if mode!="Benchmark":
        app.run("Bericht",lambda p:report(app.s,mode,p))
        return
    dataset = code(SETS,opts["Bestand · Benchmark"])
    if dataset=="validation" and not messagebox.askyesno("Validierung","Nur zur getrennten Endprüfung exportieren?"):
        return
    selected = {"Beide":"both","Legitim":"legitimate","Spam":"spam"}[opts["Klasse · Benchmark"]]
    if opts["Format · Benchmark"]=="EML":
        opts.update({"Pro ZIP · Nachrichten":"500","Pro ZIP · MiB":"128"})
    if not all(opts[k].isdecimal() and len(opts[k])<=4 and 1<=int(opts[k])<=limit for k,limit in
               (("Pro ZIP · Nachrichten",2000),("Pro ZIP · MiB",256))):
        messagebox.showerror("Archivgrenzen","Pro ZIP 1 bis 2000 Nachrichten und 1 bis 256 MiB eingeben.")
        return
    app.run("Export",lambda p:export(app.s,dataset,selected,opts["Format · Benchmark"]=="ZIP",
                                     int(opts["Pro ZIP · Nachrichten"]),int(opts["Pro ZIP · MiB"]),p))


def setup(root, start):
    panel = ttk.Frame(root,padding=30)
    panel.pack(expand=True)
    ttk.Label(panel,text="Roundup Plus   /   Corpus Manager",style="Title.TLabel").pack(anchor="w")
    ttk.Label(panel,text="Wählen Sie einen leeren lokalen Ordner oder einen bestehenden Korpus.\n"
              "Kein Git- oder Cloud-Ordner. E-Mails und Datenbank sind unverschlüsselt.\n"
              "Nutzen Sie ein zugriffsgeschütztes Laufwerk.",padding=(0,14)).pack()
    bar = ttk.Frame(panel)
    bar.pack(anchor="w")

    def choose():
        path = filedialog.askdirectory(title="Privates Arbeitsverzeichnis")
        if path:
            start(path,panel)

    def recover():
        src = filedialog.askdirectory(title="Sicherungsordner mit corpus.sqlite3")
        dst = src and filedialog.askdirectory(title="Neuer leerer Zielordner")
        if dst:
            job(root,"Wiederherstellung",lambda p:restore(src,dst,p),lambda path:start(path,panel))

    button(bar,"Arbeitsordner wählen",choose,"Accent.TButton")
    button(bar,"Sicherung wiederherstellen",recover)
