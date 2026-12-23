"""Exercise the actual Tk buttons on synthetic data. No user files or screen scraping."""
from practice import setup, corpus, Path, tempfile, time
from unittest.mock import patch
from app import tk, ttk, App, style
from workspace import Workspace


def run(s,truth):
    root = tk.Tk()
    try:
        style(root)
        win = Workspace(App(root,s))
        win.auto.set(False)
        root.update()
        start = time.perf_counter()
        views = 0
        with patch("assistant_ui.messagebox.askyesnocancel",return_value=True):
            for _ in range(sum(g[0]["joint"] for g in win.data.values())):
                win.next_group()
                root.update()
                modal = win.w.grab_current()
                buttons = {b.cget("text"):b for frame in modal.winfo_children() for b in frame.winfo_children()
                           if isinstance(b,(ttk.Radiobutton,ttk.Button))}
                for _ in range(100):
                    if not modal.winfo_exists():
                        break
                    buttons["Legitim"].invoke()
                    buttons["Nächste / Abschließen"].invoke()
                    views += 1
                    root.update()
                assert not modal.winfo_exists()
        count = len(win.staged)
        with patch("assistant_ui.messagebox.askyesno",return_value=True),patch.object(win,"run"):
            win.save.invoke()
        assert sum(r["origin"]=="Repräsentativ geprüft" for r in s.rows())==views
        print(count,views,round(time.perf_counter()-start,3))
    finally:
        root.destroy()


if __name__=="__main__":
    with tempfile.TemporaryDirectory() as tmp:
        store,truth = setup(Path(tmp).resolve(),corpus())
        try:
            run(store,truth)
        finally:
            store.db.close()
