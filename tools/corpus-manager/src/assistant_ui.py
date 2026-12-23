"""Guided review. No classification is written until the final confirmation."""
import tkinter as tk
from tkinter import ttk, messagebox
from tkinter.scrolledtext import ScrolledText
from collections import Counter

from dialogs import button, form, NAVY, TEAL
from preparation import grouped, partition, control, metrics
from review import DEFAULT, commit_reviews, READY, JOINT, ALERT, SINGLE, DONE
from store import CLASSES
from domains import company


class Guided:
    def toolbar(self):
        bar = ttk.Frame(self.w)
        bar.pack(fill="x",padx=8)
        self.staged = {}
        self.auto = tk.BooleanVar(self.w,True)
        self.area = ttk.Combobox(bar,state="readonly",width=27,
                                 values=["Arbeitsliste",READY,JOINT,ALERT,SINGLE,DONE,"Expertenansicht"])
        self.area.current(0)
        self.area.pack(side="left")
        self.area.bind("<<ComboboxSelected>>",lambda e:self.reset())
        button(bar,"Nächste Gruppe prüfen",self.next_group,"Accent.TButton")
        button(bar,"Gruppe prüfen",self.inspect_group)
        self.save = button(bar,"Geprüfte bestätigen",self.finish)
        ttk.Checkbutton(bar,text="Weiter",variable=self.auto).pack(side="left")
        button(bar,"Prüfplan …",self.configure_review)

    def configure_review(self):
        key = "Sichtungen je Stufe"
        domain = "Eigene Firmen-Domains (Komma)"
        opts = form(self.w,"Gruppenprüfung · Entwicklung",[
            (key,",".join(map(str,self.s.get("sampling",DEFAULT))),None),
            (domain,",".join(self.s.get("companies",[])),None)])
        if not opts:
            return
        names = {x.strip().lower() for x in opts[domain].split(",") if x.strip()}
        values = opts[key].split(",")
        if (len(values)!=6 or not all(v.strip().isdecimal() and len(v)<5 and a<=int(v)<=b
                for v,a,b in zip(values,DEFAULT,(1,2,5,15,50,100))) or
                not all(company(x,names) for x in names)):
            messagebox.showerror("Prüfplan","Stufen 1 / 2 / 3–5 / 6–15 / 16–50 / 51–100. "
                                 "Mindestens 1,1,2,3,4,5. Keine gemeinsamen Provider.",parent=self.w)
            return
        if names and not messagebox.askyesno("Unternehmen","Alle angegebenen Domains exklusiv je einem Unternehmen zugeordnet? "
                                             "Keine Versanddienste oder geteilten Domains zulassen.",parent=self.w):
            return
        self.s.configure("sampling",list(map(int,values)))
        self.s.configure("companies",sorted(names))
        self.run()

    def next_group(self):
        if not self.current():
            return
        for gid in self.groups.get_children():
            if gid not in self.overrides and gid not in self.staged and self.data[gid][0]["joint"] and self.lens=="Vorlagen":
                self.groups.selection_set(gid)
                self.groups.see(gid)
                self.inspect_group()
                return
        if self.staged:
            self.finish()
        else:
            messagebox.showinfo("Prüfung","Keine offene Prüfgruppe in dieser Ansicht.",parent=self.w)

    def inspect_group(self):
        ids = self.groups.selection()
        if not self.current():
            return
        if (len(ids)!=1 or ids[0] in self.overrides or self.filters or self.subset is not None or self.lens!="Vorlagen"
                or not self.data[ids[0]][0]["joint"]):
            messagebox.showinfo("Gruppenprüfung","Eine vollständige Prüfgruppe ohne Filter auswählen.",parent=self.w)
            return
        gid = ids[0]
        self.staged.pop(gid,None)
        self.save.config(text=f"Geprüfte bestätigen ({len(self.staged)})")
        group = self.data[gid]
        sample = group[0]["sample_ids"]
        votes = {}
        win = tk.Toplevel(self.w)
        win.title("Gruppe prüfen · Entwicklung")
        win.transient(self.w)
        win.grab_set()
        heading = tk.Label(win,bg=NAVY,fg="white",font=("Segoe UI",12,"bold"),padx=15,pady=12,anchor="w")
        heading.pack(fill="x")
        info = ttk.Label(win,padding=10,foreground=TEAL)
        info.pack(fill="x")
        body = ScrolledText(win,width=94,height=19,wrap="word",padx=14,pady=10,font=("Segoe UI",10))
        body.pack(fill="both",expand=True)
        bar = ttk.Frame(win,padding=6)
        bar.pack(fill="x")
        category = ttk.Combobox(bar,values=self.app.categories,state="readonly",width=22)
        category.pack(side="left",padx=5)
        choice = tk.StringVar(win)
        for label in ("legitimate","spam","phishing","uncertain"):
            ttk.Radiobutton(bar,text=CLASSES[label],variable=choice,value=label).pack(side="left",padx=4)
        foot = ttk.Frame(win,padding=6)
        foot.pack(fill="x")

        def close():
            win.destroy()
            self.w.grab_set()

        def display():
            sha = sample[len(votes)]
            r = self.index[sha]
            self.members.selection_set(sha)
            self.members.see(sha)
            heading.config(text=f"{len(group)} Nachrichten   ·   Repräsentative Prüfung {len(votes)+1} von {len(sample)}   ·   0 offene Auffälligkeiten in der Gruppe")
            label = "Noch offen" if r["proposal"]=="uncertain" else CLASSES[r["proposal"]]
            info.config(text=f'{r["similarity"]}   |   Klasse · {label}   |   {r["support"]} Referenztag(e)   |   Kategorie · {r["suggested"]}')
            category.set(r["suggested"])
            choice.set("")
            body.config(state="normal")
            body.delete("1.0","end")
            body.insert("1.0",r["reason"]+"\n\n"+self.s.detail(sha))
            body.config(state="disabled")

        def separate(action):
            sha = sample[min(len(votes),len(sample)-1)]
            close()
            if action=="Fehler":
                control(self.s,{r["rule"] for r in group},"Nachprüfen")
            else:
                partition(self.s,[sha] if action=="Teilen" else [r["sha"] for r in group],action)
            self.run()

        def advance():
            if not choice.get() or not category.get():
                messagebox.showinfo("Gruppenprüfung","Bitte Klasse und Kategorie wählen.",parent=win)
                return
            sha = sample[len(votes)]
            vote = choice.get(),category.get()
            if (choice.get()=="uncertain" or (votes and vote!=next(iter(votes.values())))
                    or (not votes and any(r["proposal"] not in ("uncertain",choice.get()) for r in group))):
                messagebox.showwarning("Widerspruch","Sammelbestätigung gesperrt. Vorschläge erneut prüfen.",parent=win)
                separate("Fehler")
                return
            votes[sha] = vote
            if len(votes)<len(sample):
                display()
                return
            summary = (f"{len(votes)} individuell geprüft · {len(group)-len(votes)} weitere Nachrichten\n"
                       f"0 offene Auffälligkeiten · Entwicklung · {CLASSES[vote[0]]} · {vote[1]}\n"
                       "Zur Bestätigung vormerken? Nein öffnet die Aufteilung. Abbrechen stellt zurück.")
            result = messagebox.askyesnocancel("Prüfergebnis",summary,parent=win)
            if result is None:
                separate("Zurückstellen")
                return
            close()
            if result:
                self.staged[gid] = votes
                self.draw()
                if self.auto.get():
                    self.w.after_idle(self.next_group)
            else:
                self.groups.selection_set(gid)
                messagebox.showinfo("Aufteilen","Mitglieder markieren und Aufteilen wählen.",parent=self.w)

        button(bar,"Nächste / Abschließen",advance,"Accent.TButton")
        button(foot,"Aus Gruppe entfernen",lambda:separate("Teilen"))
        button(foot,"Abweichung melden",lambda:separate("Fehler"))
        button(foot,"Zurückstellen",lambda:separate("Zurückstellen"))
        button(foot,"Schließen",close)
        win.protocol("WM_DELETE_WINDOW",close)
        self.w.update_idletasks()
        self.open_group()
        display()

    def finish(self):
        if not self.current() or not self.staged:
            return
        selected = set(self.groups.selection()) & self.staged.keys()
        if self.area.get()==READY and not selected:
            return
        chosen = selected if self.area.get()==READY else self.staged
        reviews = {k:self.staged[k] for k in chosen}
        groups = grouped(self.rows)
        labels,categories = Counter(),Counter()
        for gid,votes in reviews.items():
            label,category = next(iter(votes.values()))
            labels[CLASSES[label]] += len(groups[gid])
            categories[category] += len(groups[gid])
        n = sum(labels.values())
        seen = sum(map(len,reviews.values()))
        summary = (f"{len(reviews)} Gruppen · {n} Nachrichten → Entwicklung · Postfächer unverändert\n"
                   f"{seen} individuell geprüft · {n-seen} nur gesammelt\n"
                   f"Ausgeschlossene Auffälligkeiten im Bestand · {metrics(self.rows)['Auffälligkeiten']}\n"
                   + "\n".join(f"{k} · {v}" for c in (labels,categories) for k,v in c.items()))
        if messagebox.askyesno("Ausdrücklich gesammelt bestätigen?",summary,parent=self.w):
            commit_reviews(self.s,self.rows,reviews)
            self.run()
