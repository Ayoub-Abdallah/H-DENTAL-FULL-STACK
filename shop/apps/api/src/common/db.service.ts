import { Injectable } from '@nestjs/common';
import { env } from 'cloudflare:workers';

export type Param = string | number | null;

/** Thin wrapper over the D1 binding. All SQL in the app goes through here. */
@Injectable()
export class DbService {
  get d1(): D1Database {
    return env.DB;
  }

  prepare(sql: string, params: Param[] = []): D1PreparedStatement {
    return this.d1.prepare(sql).bind(...params.map((p) => (p === undefined ? null : p)));
  }

  async all<T = Record<string, any>>(sql: string, params: Param[] = []): Promise<T[]> {
    const res = await this.prepare(sql, params).all<T>();
    return res.results ?? [];
  }

  async first<T = Record<string, any>>(sql: string, params: Param[] = []): Promise<T | null> {
    return (await this.prepare(sql, params).first<T>()) ?? null;
  }

  async run(sql: string, params: Param[] = []): Promise<D1Result> {
    return this.prepare(sql, params).run();
  }

  async insert(sql: string, params: Param[] = []): Promise<number> {
    const res = await this.run(sql, params);
    return Number(res.meta.last_row_id);
  }

  async batch(statements: D1PreparedStatement[]): Promise<D1Result[]> {
    if (!statements.length) return [];
    return this.d1.batch(statements);
  }
}
