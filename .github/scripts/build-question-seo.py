#!/usr/bin/env python3
"""Build standalone public question pages; never publish private answers or prompts."""
import json, html, pathlib, re, xml.etree.ElementTree as ET
ROOT=pathlib.Path(__file__).resolve().parents[2]
BASE="https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
def build(out):
    out=pathlib.Path(out)
    catalog=json.loads((ROOT/"moment/questions.json").read_text(encoding="utf-8"))
    qs=catalog["questions"]; cats={c["id"]:c for c in catalog["categories"]}
    assert len(qs)==300 and len({q["id"] for q in qs})==300
    assert len(cats)==12 and all(sum(q["category"]==k for q in qs)==25 for k in cats)
    esc=html.escape
    def write(path,title,description,body):
        url=BASE+"/"+path.removesuffix("index.html")
        target=out/path; target.parent.mkdir(parents=True,exist_ok=True)
        target.write_text(f'<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{esc(title)} | Нумерология онлайн</title><meta name="description" content="{esc(description)}"><link rel="canonical" href="{esc(url)}"><style>body{{font:17px/1.65 system-ui,sans-serif;color:#242b28;background:#fafbf9;margin:0}}main{{max-width:760px;margin:auto;padding:32px 20px}}a{{color:#245d45}}h1{{line-height:1.2}}li{{margin:10px 0}}.cta{{display:inline-block;background:#245d45;color:white;padding:13px 22px;border-radius:10px;text-decoration:none}}</style></head><body><main><nav><a href="/">Нумерология онлайн</a> · <a href="/questions/">300 вопросов</a></nav>{body}<footer><p><a href="/moment/">Перейти к персональным расчётам</a></p></footer></main></body></html>',encoding="utf-8")
        return url
    urls=[]
    def link(q):return f'<li><a href="/questions/{q["id"]}/">{esc(q["title"])}</a></li>'
    for q in qs:
        assert re.fullmatch(r"[a-z]+-\d{3}",q["id"])
        c=cats[q["category"]]; t=q["title"]
        dates="свою дату рождения и дату рождения партнёра" if q.get("mode")=="partner" else "свою дату рождения"
        related=[x for x in qs if x["category"]==q["category"] and x["id"]!=q["id"]][:6]
        body=f'<p><a href="/questions/{c["id"]}/">{esc(c["title"])}</a></p><h1>{esc(t)}</h1><p>Нумерологический разбор по дате рождения: {esc(c["description"])}. В разделе «300 вопросов» можно рассмотреть этот вопрос с учётом личных циклов.</p><h2>Как получить персональный разбор</h2><p>Откройте раздел, выберите вопрос «{esc(t)}» и укажите {dates}. Условия доступа и стоимость отображаются в приложении перед оплатой.</p><p><a class="cta" href="/moment/">Открыть расчёт</a></p><p>Нумерология помогает размышлять о ситуации, но не устанавливает чужие чувства, факты или будущие события.</p><h2>Другие вопросы по теме</h2><ul>{"".join(map(link,related))}</ul>'
        urls.append(write(f'questions/{q["id"]}/index.html',t+" Нумерология по дате рождения",t+" Персональный нумерологический разбор. "+c["description"],body))
    for k,c in cats.items():
        urls.append(write(f'questions/{k}/index.html',c["title"],c["description"],f'<h1>{esc(c["title"])}</h1><p>{esc(c["description"])}</p><ul>{"".join(link(q) for q in qs if q["category"]==k)}</ul>'))
    urls.append(write("questions/index.html","300 вопросов по дате рождения","Нумерология: отношения, деньги, работа, будущее и другие жизненные вопросы.",'<h1>300 вопросов по дате рождения</h1>'+''.join(f'<h2><a href="/questions/{k}/">{esc(c["title"])}</a></h2><ul>{"".join(link(q) for q in qs if q["category"]==k)}</ul>' for k,c in cats.items())))
    ns="http://www.sitemaps.org/schemas/sitemap/0.9"
    ET.register_namespace("",ns)
    tree=ET.Element("{"+ns+"}urlset")
    for url in urls: ET.SubElement(ET.SubElement(tree,"{"+ns+"}url"),"{"+ns+"}loc").text=url
    ET.ElementTree(tree).write(out/"questions-sitemap.xml",encoding="utf-8",xml_declaration=True)
    assert len(urls)==313
    print("Generated 300 question pages, 12 category pages, 1 index and sitemap")
if __name__=="__main__":
    import sys
    build(sys.argv[1] if len(sys.argv)>1 else str(ROOT/"build-question-seo"))
