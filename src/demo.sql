INSERT INTO projects(slug,demo,synced_at) VALUES('demo/pulse',1,CURRENT_TIMESTAMP);
INSERT INTO cycles(demo,title,starts,ends) VALUES(1,'Первый спринт',date('now','-3 days'),date('now','+10 days'));
INSERT INTO tickets(demo,title,owner,cycle_id,stage,priority,due,created_at,updated_at)
VALUES(1,'Проверить сборку','249853300',last_insert_rowid(),'doing','high',date('now'),CURRENT_TIMESTAMP,CURRENT_TIMESTAMP);
INSERT INTO agenda(demo,title,day,time,kind) VALUES(1,'Планирование',date('now'),'09:00','meeting');
INSERT INTO pulls(project_id,number,title,author,waiting,opened)
SELECT id,1,'Обновить графики','qqqqzzzzm',1,datetime('now','-27 hours') FROM projects WHERE slug='demo/pulse';
INSERT INTO runs(project_id,run,attempt,workflow,result,finished)
SELECT id,1,1,'Docker','success',CURRENT_TIMESTAMP FROM projects WHERE slug='demo/pulse';
INSERT INTO git_commits(project_id,sha,author,github_id,subject,committed_at)
SELECT id,'demo001','Lectios-name','249831301','Добавить отчёт',CURRENT_TIMESTAMP FROM projects WHERE slug='demo/pulse';
